<?php

namespace App\Domains\WellTesting\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Services\PackageAccess;
use App\Models\Department;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackageTestContext
{
    public function canCreate(User $user): bool
    {
        $department = Department::active()->where('code', 'WELL_TESTING')->first();
        if (! $department) {
            return false;
        }
        $access = app(PackageAccess::class);

        return $user->supervises('WELL_TESTING') || $access->admin($user, $department->id)
         || $access->delegated($user, $department->id, 'coordinate')
         || $access->activeGrants($user)->where('department_id', $department->id)->whereJsonContains('capabilities', 'coordinate')->exists();
    }

    public function at(array $data): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['test_date'].' '.$data['test_time'], config('well_testing.timezone', 'Asia/Dubai'))->utc();
    }

    public function eligible(User $user, EquipmentPackage $package, CarbonImmutable $at): bool
    {
        if ($package->status !== 'available' || ! $package->department?->is_active || $package->department->code !== 'WELL_TESTING') {
            return false;
        }
        $access = app(PackageAccess::class);

        return $access->admin($user, $package->department_id) || $access->delegated($user, $package->department_id, 'coordinate', $package->id)
         || ($user->supervises('WELL_TESTING') && $this->supervisors($package, $at)->where('user_id', $user->id)->exists());
    }

    private function supervisors(EquipmentPackage $package, CarbonImmutable $at)
    {
        return $package->assignments()->where('job', 'supervisor')->where('starts_at', '<=', $at)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    public function describe(EquipmentPackage $package, CarbonImmutable $at): array
    {
        $assignments = $this->supervisors($package, $at)->with('user')->get();
        $assignment = $assignments->count() === 1 ? $assignments->first() : null;
        $supervisor = $assignment?->user;
        $valid = $supervisor && $supervisor->supervises('WELL_TESTING');
        $equipment = DB::table('package_equipment as pe')->join('test_vessels as e', 'e.id', '=', 'pe.test_vessel_id')
            ->where('pe.equipment_package_id', $package->id)->where('pe.starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('pe.ends_at')->orWhere('pe.ends_at', '>', $at))->whereNull('e.deleted_at')->orderBy('e.name')->get(['e.id', 'e.name', 'e.code'])->toArray();

        return ['id' => $package->id, 'code' => $package->code, 'name' => $package->name, 'department' => $package->department->name,
            'assignment_id' => $valid ? $assignment->id : null, 'supervisor_id' => $valid ? $supervisor->id : null, 'supervisor' => $valid ? $supervisor->name : null,
            'equipment' => $equipment, 'ready' => (bool) $valid,
            'message' => $valid ? 'Supervisor selected from the package assignment at the scheduled time.' : ($assignments->count() > 1 ? 'Overlapping supervisor assignments. Ask your department admin to correct the roster.' : 'No eligible supervisor is assigned at this time. Choose another time or ask your department admin to update the roster.')];
    }

    public function options(User $user, CarbonImmutable $at): array
    {
        return EquipmentPackage::with('department')->where('status', 'available')->whereHas('department', fn ($q) => $q->where('code', 'WELL_TESTING')->where('is_active', true))->orderBy('name')->get()
            ->filter(fn ($p) => $this->eligible($user, $p, $at))->map(fn ($p) => $this->describe($p, $at))->values()->all();
    }

    public function resolve(User $user, int $id, CarbonImmutable $at): array
    {
        // The roster and equipment services also lock this package before changing its history.
        $package = EquipmentPackage::with('department')->whereKey($id)->lockForUpdate()->first();
        if (! $package || ! $this->eligible($user, $package, $at)) {
            throw ValidationException::withMessages(['equipment_package_id' => 'This package is not available to you at the scheduled time.']);
        }
        $snapshot = $this->describe($package, $at);
        if (! $snapshot['ready']) {
            throw ValidationException::withMessages(['equipment_package_id' => $snapshot['message']]);
        }

        return [$package, $snapshot];
    }
}
