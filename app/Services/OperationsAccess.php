<?php

namespace App\Services;

use App\Models\DepartmentAppointment;
use App\Models\OperationTeamMember;
use App\Models\TVTestRequestWell;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OperationsAccess
{
    public function supervisor(User $user, string $code): bool
    {
        return $user->isStrictAdmin() || DepartmentAppointment::where('user_id', $user->id)->where('job', 'supervisor')->whereHas('department', fn ($q) => $q->where('code', $code)->where('is_active', true))->exists();
    }

    public function allows(User $user, string $code, string $capability = 'view'): bool
    {
        if ($this->supervisor($user, $code)) {
            return true;
        }

        return OperationTeamMember::where('user_id', $user->id)->whereNull('released_at')->whereJsonContains('capabilities', $capability)->whereHas('team.department', fn ($q) => $q->where('code', $code)->where('is_active', true))->exists();
    }

    public function execute(User $user, TVTestRequestWell $well, string $capability = 'record'): bool
    {
        if ($user->isStrictAdmin()) {
            return true;
        }
        if (! $well->supervisor_id) {
            return $user->can('record_live_well_tests');
        } // Legacy unassigned tests.
        if ($well->supervisor_id == $user->id && $this->supervisor($user, 'WELL_TESTING')) {
            return true;
        }
        if (! in_array($user->id, [$well->operator_id, $well->assistant_id])) {
            return false;
        }

        return OperationTeamMember::where('user_id', $user->id)->where('operation_team_id', $well->team_id)->whereNull('released_at')->whereJsonContains('capabilities', $capability)->exists();
    }

    public function audit(User $actor, string $event, string $type, int $id, array $details = []): void
    {
        DB::table('operation_audits')->insert(['actor_id' => $actor->id, 'event' => $event, 'subject_type' => $type, 'subject_id' => $id, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }
}
