<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Services\PackageAccess;
use App\Domains\Stimulation\Models\PackageStimulationEquipment;
use App\Domains\Stimulation\Models\StimulationEquipment;
use App\Domains\Stimulation\Services\PackageReadiness;
use App\Domains\Stimulation\Services\StimulationEquipmentService;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StimulationPackageController extends StimulationBaseController
{
    public function index(PackageReadiness $readiness)
    {
        $packages = EquipmentPackage::whereHas('department', fn ($q) => $q->where('code', 'STIMULATION'))
            ->with(['deployments' => fn ($q) => $q->with('site')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))])
            ->orderBy('name')->get();
        $equipmentCounts = PackageStimulationEquipment::active()->whereIn('equipment_package_id', $packages->pluck('id'))
            ->selectRaw('equipment_package_id, count(*) as c')->groupBy('equipment_package_id')->pluck('c', 'equipment_package_id');
        $supervisors = \App\Domains\Packages\Models\PackageAssignment::with('user')->whereIn('equipment_package_id', $packages->pluck('id'))->where('job', 'supervisor')
            ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get()->keyBy('equipment_package_id');
        $packages->each(function ($p) use ($readiness, $equipmentCounts, $supervisors) {
            $p->verdict = $readiness->verdict($readiness->check($p));
            $p->equipmentCount = $equipmentCounts[$p->id] ?? 0;
            $p->supervisorName = $supervisors[$p->id]->user->name ?? null;
        });

        return view('stimulation.packages.index', ['packages' => $packages, 'canAdminister' => $this->access()->can(auth()->user(), 'administer')]);
    }

    public function store(Request $r)
    {
        $this->allow('administer');
        $d = $r->validate(['name' => 'required|string|max:160', 'code' => 'required|string|max:60|unique:equipment_packages,code', 'notes' => 'nullable|string|max:2000']);
        $department = Department::active()->where('code', 'STIMULATION')->firstOrFail();
        $package = EquipmentPackage::create($d + ['department_id' => $department->id]);

        return redirect()->route('stimulation.packages.show', $package)->with('success', 'Stimulation package created. Add its equipment and crew next.');
    }

    public function show(EquipmentPackage $package, PackageReadiness $readiness)
    {
        $this->stimulationPackage($package);
        $user = auth()->user();
        $checks = $readiness->check($package);
        $crew = $package->assignments()->with('user')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get()
            ->sortBy(fn ($a) => -(\App\Domains\Stimulation\Services\StimulationAccess::RANK[$a->job] ?? 0))->values();
        $periods = PackageStimulationEquipment::where('equipment_package_id', $package->id)->with('equipment')->orderByRaw('ends_at is not null')->orderByDesc('starts_at')->get();
        $current = $periods->filter(fn ($p) => $p->starts_at->lte(now()) && (! $p->ends_at || $p->ends_at->gt(now())));
        $takenIds = PackageStimulationEquipment::active()->pluck('stimulation_equipment_id');
        $available = StimulationEquipment::active()->whereNotIn('id', $takenIds)->orderBy('name')->get();
        $deployment = $package->deployments()->with('site')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('starts_at')->first();
        $canManage = $this->access()->can($user, 'manage_equipment', $package);
        $generic = config('packages.enabled') && app(PackageAccess::class)->allows($user, $package);

        return view('stimulation.packages.show', compact('package', 'checks', 'crew', 'periods', 'current', 'available', 'deployment', 'canManage', 'generic') + [
            'verdict' => $readiness->verdict($checks),
            'onBoard' => app(\App\Domains\Stimulation\Services\ChemicalStockService::class)->onBoard($package),
            'canStock' => $this->access()->can($user, 'record', $package),
            'capacityByType' => $current->map->equipment->filter()->groupBy('equipment_type')->map->count(),
        ]);
    }

    public function attach(Request $r, EquipmentPackage $package, StimulationEquipmentService $service)
    {
        $this->stimulationPackage($package);
        $d = $r->validate(['stimulation_equipment_id' => 'required|integer|exists:stimulation_equipment,id', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date']);
        $start = isset($d['starts_at']) ? Carbon::parse($d['starts_at'], 'Asia/Dubai')->utc() : now();
        $end = isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : null;
        $service->attach($r->user(), $package, StimulationEquipment::findOrFail($d['stimulation_equipment_id']), $start, $end);

        return back()->with('success', 'Equipment added to the package.');
    }

    public function release(Request $r, EquipmentPackage $package, PackageStimulationEquipment $period, StimulationEquipmentService $service)
    {
        $this->stimulationPackage($package);
        $d = $r->validate(['ends_at' => 'nullable|date']);
        $end = isset($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Dubai')->utc() : now();
        $service->release($r->user(), $package, $period, $end);

        return back()->with('success', 'Equipment released from the package; history kept.');
    }
}
