<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalRequest;
use App\Domains\Stimulation\Models\StimulationEquipment;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Domains\Stimulation\Services\PackageReadiness;

class StimulationController extends StimulationBaseController
{
    public function dashboard(PackageReadiness $readiness)
    {
        $user = auth()->user();
        $equipment = StimulationEquipment::all();
        $byType = $equipment->groupBy('equipment_type')->map->count()->sortDesc();
        $alerts = $equipment->filter(fn ($e) => in_array($e->certState(), ['expired', 'expiring'], true))
            ->sortBy(fn ($e) => collect(array_filter([$e->certificate_expires_on, $e->next_inspection_on]))->min())->values();

        $packages = EquipmentPackage::whereHas('department', fn ($q) => $q->where('code', 'STIMULATION'))
            ->with(['deployments' => fn ($q) => $q->with('site')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))])
            ->orderBy('name')->get()
            ->each(function ($p) use ($readiness) {
                $p->checks = $readiness->check($p);
                $p->verdict = $readiness->verdict($p->checks);
            });

        $stock = app(ChemicalStockService::class);
        $lowStock = $stock->lowStock();
        $expiring = $stock->expiring(60);
        $openRequests = ChemicalRequest::whereIn('status', ['requested', 'approved', 'partially_received'])->count();

        $jobs = [
            'running' => \App\Domains\Stimulation\Models\StimulationOperation::where('status', 'in_progress')->count(),
            'awaiting' => \App\Domains\Stimulation\Models\StimulationOperation::where('status', 'completed')->count(),
            'month' => \App\Domains\Stimulation\Models\StimulationOperation::whereIn('status', ['completed', 'approved'])->where('ended_at', '>=', now()->startOfMonth())->count(),
            'success' => \App\Domains\Stimulation\Models\StimulationOperation::where('outcome', 'successful')->count(),
            'evaluated' => \App\Domains\Stimulation\Models\StimulationOperation::whereNotNull('outcome')->count(),
        ];
        $activeJobs = \App\Domains\Stimulation\Models\StimulationOperation::with(['well', 'package'])->whereIn('status', ['in_progress', 'completed'])
            ->orderByRaw("case status when 'completed' then 0 else 1 end")->latest('id')->limit(6)->get();

        return view('stimulation.dashboard', [
            'jobs' => $jobs, 'activeJobs' => $activeJobs,
            'chem' => [
                'count' => Chemical::where('is_active', true)->count(),
                'low' => $lowStock->count(),
                'expiring' => $expiring->count(),
                'open' => $openRequests,
                'pending' => ChemicalRequest::where('status', 'requested')->count(),
            ],
            'lowStock' => $lowStock->take(6),
            'expiringLots' => $expiring->take(6),
            'canApprove' => $this->access()->can($user, 'approve'),
            'stats' => [
                'equipment' => $equipment->count(),
                'active' => $equipment->where('status', 'active')->count(),
                'maintenance' => $equipment->where('status', 'maintenance')->count(),
                'out' => $equipment->where('status', 'out_of_service')->count(),
                'packages' => $packages->count(),
                'ready' => $packages->where('verdict', 'ready')->count(),
                'deployed' => $packages->filter(fn ($p) => $p->deployments->isNotEmpty())->count(),
                'alerts' => $alerts->count(),
            ],
            'byType' => $byType,
            'alerts' => $alerts->take(8),
            'packages' => $packages,
            'level' => $this->access()->level($user),
            'canManage' => $this->access()->can($user, 'manage_equipment'),
            'canAdminister' => $this->access()->can($user, 'administer'),
        ]);
    }
}
