<?php

namespace App\Domains\Packages\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageDeployment;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackageDeploymentService
{
    public function deploy(User $actor, EquipmentPackage $package, Tower $site, string $environment, Carbon $start, ?Carbon $end, string $notes = ''): PackageDeployment
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $package->department_id) || app(PackageAccess::class)->allows($actor, $package, 'deploy'), 403);

        return DB::transaction(function () use ($actor, $package, $site, $environment, $start, $end, $notes) {
            $package = EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            if (! in_array($environment, ['onshore', 'offshore']) || ($end && $end->lte($start))) {
                throw ValidationException::withMessages(['deployment' => 'Select the environment and a valid deployment period.']);
            }
            if ($package->deployments()->when($end, fn ($q) => $q->where('starts_at', '<', $end))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'Close the previous deployment before moving this package.']);
            }
            $record = $package->deployments()->create(['tower_id' => $site->id, 'environment' => $environment, 'starts_at' => $start, 'ends_at' => $end, 'notes' => $notes, 'created_by' => $actor->id]);
            app(OperationsAccess::class)->audit($actor, 'package.deployed', 'package', $package->id, ['deployment_id' => $record->id, 'tower_id' => $site->id]);

            return $record;
        }, 3);
    }

    public function attachEquipment(User $actor, EquipmentPackage $package, TestVessel $equipment, Carbon $start, ?Carbon $end): void
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $package->department_id), 403);
        DB::transaction(function () use ($actor, $package, $equipment, $start, $end) {
            $equipment = TestVessel::whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            if ($equipment->department_id && $equipment->department_id !== $package->department_id) {
                throw ValidationException::withMessages(['equipment' => 'Equipment belongs to another department.']);
            }
            if (! $equipment->department_id) {
                $equipment->update(['department_id' => $package->department_id]);
            }
            if ($end && $end->lte($start)) {
                throw ValidationException::withMessages(['ends_at' => 'End must be after start.']);
            }
            if (DB::table('package_equipment')->where('test_vessel_id', $equipment->id)->when($end, fn ($q) => $q->where('starts_at', '<', $end))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->exists()) {
                throw ValidationException::withMessages(['equipment' => 'Equipment already belongs to a package during this period.']);
            }
            DB::table('package_equipment')->insert(['equipment_package_id' => $package->id, 'test_vessel_id' => $equipment->id, 'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(), 'updated_at' => now()]);
            app(OperationsAccess::class)->audit($actor, 'package.equipment.attached', 'package', $package->id, ['equipment_id' => $equipment->id]);
        }, 3);
    }
}
