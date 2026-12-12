<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\PackageStimulationEquipment;
use App\Domains\Stimulation\Models\StimulationEquipment;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Allocation of stimulation equipment to packages. A piece belongs to one package at a time. */
class StimulationEquipmentService
{
    public function attach(User $actor, EquipmentPackage $package, StimulationEquipment $equipment, Carbon $start, ?Carbon $end): PackageStimulationEquipment
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'manage_equipment', $package), 403);

        return DB::transaction(function () use ($actor, $package, $equipment, $start, $end) {
            $package = EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            $equipment = StimulationEquipment::whereKey($equipment->id)->lockForUpdate()->firstOrFail();

            if (! app(StimulationAccess::class)->isStimulationPackage($package)) {
                throw ValidationException::withMessages(['equipment' => 'This is not a stimulation package.']);
            }
            if ($equipment->status !== 'active') {
                throw ValidationException::withMessages(['equipment' => "{$equipment->name} is {$equipment->statusLabel()} and cannot be allocated."]);
            }
            if ($end && $end->lte($start)) {
                throw ValidationException::withMessages(['ends_at' => 'End must be after start.']);
            }
            $clash = PackageStimulationEquipment::where('stimulation_equipment_id', $equipment->id)
                ->when($end, fn ($q) => $q->where('starts_at', '<', $end))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))
                ->with('package')->first();
            if ($clash) {
                throw ValidationException::withMessages(['equipment' => "{$equipment->name} already belongs to package {$clash->package?->name} during this period."]);
            }

            $period = PackageStimulationEquipment::create([
                'equipment_package_id' => $package->id,
                'stimulation_equipment_id' => $equipment->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'created_by' => $actor->id,
            ]);
            app(OperationsAccess::class)->audit($actor, 'stimulation.equipment.attached', 'package', $package->id, ['equipment_id' => $equipment->id, 'period_id' => $period->id]);

            return $period;
        }, 3);
    }

    /** Close an open allocation; history is kept. */
    public function release(User $actor, EquipmentPackage $package, PackageStimulationEquipment $period, Carbon $end): void
    {
        abort_unless(app(StimulationAccess::class)->can($actor, 'manage_equipment', $package), 403);
        abort_unless($period->equipment_package_id === $package->id, 404);

        DB::transaction(function () use ($actor, $package, $period, $end) {
            $period = PackageStimulationEquipment::whereKey($period->id)->lockForUpdate()->firstOrFail();
            if ($period->ends_at && $period->ends_at->lte(now())) {
                throw ValidationException::withMessages(['ends_at' => 'This allocation is already closed.']);
            }
            if ($end->lte($period->starts_at)) {
                throw ValidationException::withMessages(['ends_at' => 'End must be after the allocation start.']);
            }
            $period->update(['ends_at' => $end]);
            app(OperationsAccess::class)->audit($actor, 'stimulation.equipment.released', 'package', $package->id, ['period_id' => $period->id, 'ends_at' => $end->toIso8601String()]);
        });
    }
}
