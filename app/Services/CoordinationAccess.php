<?php

namespace App\Services;

use App\Models\Department;
use App\Models\OperationTeam;
use App\Models\User;

class CoordinationAccess
{
    public function coordinates(User $user, ?int $departmentId = null): bool
    {
        if ($user->isStrictAdmin()) {
            return true;
        }
        if ($departmentId !== null && $departmentId <= 0) {
            return false;
        }

        return $user->appointments()->where('job', 'coordinator')->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))->whereHas('department', fn ($q) => $q->where('is_active', true))->exists();
    }

    public function departmentIds(User $user): array
    {
        if ($user->isStrictAdmin()) {
            return Department::active()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $ids = $user->appointments()->whereIn('job', ['supervisor', 'coordinator'])->whereHas('department', fn ($q) => $q->where('is_active', true))->pluck('department_id')->all();

        return array_values(array_unique(array_map('intval', array_merge($ids, app(MyWork::class)->supervisedDepartments($user)))));
    }

    public function enter(User $user): bool
    {
        return count($this->departmentIds($user)) > 0;
    }

    public function department(User $user, int $id): bool
    {
        return in_array($id, $this->departmentIds($user), true);
    }

    public function team(User $user, OperationTeam $team): bool
    {
        return $this->department($user, (int) $team->department_id) && ($this->coordinates($user, (int) $team->department_id) || (int) $team->supervisor_id === $user->id);
    }
}
