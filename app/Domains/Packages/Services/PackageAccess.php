<?php

namespace App\Domains\Packages\Services;

use App\Domains\Packages\Models\CoordinationGrant;
use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Department;
use App\Models\User;

class PackageAccess
{
    public function admin(User $u, int $d): bool
    {
        return Department::active()->whereKey($d)->exists() && ($u->isStrictAdmin() || $u->appointments()->where('department_id', $d)->where('job', 'department_admin')->exists());
    }

    public function activeGrants(User $u)
    {
        return CoordinationGrant::where('user_id', $u->id)->whereNull('revoked_at')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function departmentIds(User $u): array
    {
        return $u->isStrictAdmin() ? Department::active()->pluck('id')->all() : $u->appointments()->where('job', 'department_admin')->whereHas('department', fn ($q) => $q->where('is_active', true))->pluck('department_id')->all();
    }

    public function delegated(User $u, int $d, string $ability, ?int $p = null): bool
    {
        if (Department::active()->whereKey($d)->exists() && in_array($ability, ['view', 'request_crew', 'deploy', 'coordinate']) && $u->appointments()->where('department_id', $d)->where('job', 'coordinator')->exists()) {
            return true;
        }

return Department::active()->whereKey($d)->exists() && $this->activeGrants($u)->where('department_id', $d)->where(fn ($q) => $q->whereNull('equipment_package_id')->when($p, fn ($q) => $q->orWhere('equipment_package_id', $p)))->whereJsonContains('capabilities', $ability)->exists();
    }

    public function visible(User $u)
    {
        $grants = $this->activeGrants($u);

        return EquipmentPackage::whereHas('department', fn ($q) => $q->where('is_active', true))->where(function ($q) use ($u, $grants) {
            $q->whereIn('department_id', $this->departmentIds($u))->orWhereIn('department_id', $u->appointments()->where('job', 'coordinator')->select('department_id'))->orWhereHas('assignments', fn ($a) => $a->where('user_id', $u->id)->where('starts_at', '<=', now())->where(fn ($p) => $p->whereNull('ends_at')->orWhere('ends_at', '>', now())))->orWhereIn('department_id', (clone $grants)->whereNull('equipment_package_id')->select('department_id'))->orWhereIn('id', (clone $grants)->whereNotNull('equipment_package_id')->select('equipment_package_id'));
        });
    }

    public function allows(User $u, EquipmentPackage $p, string $ability = 'view'): bool
    {
        if (! $p->department?->is_active || $p->trashed()) {
            return false;
        }if ($this->admin($u, $p->department_id)) {
            return true;
        }
        if ($ability === 'view') {
            return $this->visible($u)->whereKey($p->id)->exists();
        }
        $a = $p->assignments()->where('user_id', $u->id)->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->first();
        if ($a?->job === 'supervisor' && in_array($ability,['request_crew', 'attendance', 'coordinate'])) {
            return true;
        }

        return $this->delegated($u,$p->department_id,$ability,$p->id);
    }
}
