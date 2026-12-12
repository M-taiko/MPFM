<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\PackageStimulationEquipment;

/**
 * "Can this package go to a job today?" — a checklist, not a gate.
 * Each check: [label, state (ok|warn|bad), detail].
 */
class PackageReadiness
{
    public function check(EquipmentPackage $package): array
    {
        $crew = $package->assignments()->with('user')->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get();
        $equipment = PackageStimulationEquipment::active()->where('equipment_package_id', $package->id)->with('equipment')->get()->pluck('equipment')->filter();
        $deployment = $package->deployments()->with('site')->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('starts_at')->first();

        $checks = [];
        $checks[] = $package->status === 'available'
            ? ['Package status', 'ok', 'Available']
            : ['Package status', 'bad', ucfirst($package->status)];

        $sup = $crew->firstWhere('job', 'supervisor');
        $checks[] = $sup ? ['Supervisor assigned', 'ok', $sup->user?->name] : ['Supervisor assigned', 'bad', 'No supervisor on the crew'];
        $op = $crew->firstWhere('job', 'operator');
        $checks[] = $op ? ['Operator assigned', 'ok', $op->user?->name] : ['Operator assigned', 'bad', 'No operator on the crew'];
        $checks[] = $crew->whereIn('job', ['assistant_operator', 'helper'])->isNotEmpty()
            ? ['Support crew', 'ok', $crew->whereIn('job', ['assistant_operator', 'helper'])->count().' assistant / helper']
            : ['Support crew', 'warn', 'No assistant or helper assigned'];

        $checks[] = $equipment->isNotEmpty() ? ['Equipment allocated', 'ok', $equipment->count().' item(s)'] : ['Equipment allocated', 'bad', 'No equipment in the package'];
        $checks[] = $equipment->contains('equipment_type', 'pump_unit') ? ['Pumping capability', 'ok', $equipment->where('equipment_type', 'pump_unit')->count().' pumping unit(s)'] : ['Pumping capability', 'bad', 'No pumping unit'];

        $unfit = $equipment->where('status', '!=', 'active');
        $expired = $equipment->filter(fn ($e) => $e->certState() === 'expired');
        $expiring = $equipment->filter(fn ($e) => $e->certState() === 'expiring');
        if ($unfit->isNotEmpty()) {
            $checks[] = ['Equipment condition', 'bad', $unfit->pluck('name')->implode(', ').' not in service'];
        } elseif ($expired->isNotEmpty()) {
            $checks[] = ['Certificates & inspections', 'bad', 'Expired: '.$expired->pluck('name')->implode(', ')];
        } elseif ($expiring->isNotEmpty()) {
            $checks[] = ['Certificates & inspections', 'warn', 'Due within 30 days: '.$expiring->pluck('name')->implode(', ')];
        } else {
            $checks[] = ['Certificates & inspections', 'ok', 'All current'];
        }

        $checks[] = $deployment ? ['Deployed to a site', 'ok', $deployment->site?->name.' · '.ucfirst($deployment->environment)] : ['Deployed to a site', 'warn', 'Not deployed'];

        return $checks;
    }

    /** ready = no "bad"; attention = only warnings; blocked = at least one "bad". */
    public function verdict(array $checks): string
    {
        $states = array_column($checks, 1);
        if (in_array('bad', $states, true)) {
            return 'blocked';
        }

        return in_array('warn', $states, true) ? 'attention' : 'ready';
    }
}
