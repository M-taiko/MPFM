<?php

namespace App\Services;

use App\Domains\Packages\Models\PackageAssignment;
use App\Models\DepartmentAppointment;
use App\Models\OperationTeam;
use App\Models\OperationTeamMember;
use App\Models\TVTestRequestWell;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OperationsAccess
{
    public function supervisor(User $user, string $code): bool
    {
        return $user->isStrictAdmin() || DepartmentAppointment::where('user_id', $user->id)->whereIn('job', ['supervisor', 'department_admin'])->whereHas('department', fn ($q) => $q->where('code', $code)->where('is_active', true))->exists();
    }

    public function allows(User $user, string $code, string $capability = 'view'): bool
    {
        if ($this->supervisor($user, $code)) {
            return true;
        }

        if (config('packages.enabled')) {
            $active = PackageAssignment::where('user_id', $user->id)->whereHas('package.department', fn ($q) => $q->where('code', $code)->where('is_active', true))->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->first();
            if ($active) {
                return $capability === 'view' || ($active->job !== 'helper' && in_array($capability, $active->capabilities ?? ['view', 'record', 'simulate', 'prepare_report', 'compare']));
            }
        }

        return OperationTeamMember::where('user_id', $user->id)->whereNull('released_at')->whereJsonContains('capabilities', $capability)->when(config('packages.enabled'), fn ($q) => $q->whereHas('team', fn ($t) => $t->whereNull('equipment_package_id')))->whereHas('team.department', fn ($q) => $q->where('code', $code)->where('is_active', true))->exists();
    }

    public function execute(User $user, TVTestRequestWell $well, string $capability = 'record'): bool
    {
        if ($capability === 'record' && $well->measurements_finished_at) return false;
        if ($user->isStrictAdmin() || $user->appointments()->where('job', 'department_admin')->whereHas('department', fn ($q) => $q->where('code', 'WELL_TESTING'))->exists()) {
            return true;
        }
        if ($well->request->equipment_package_id || (config('packages.enabled') && $well->team_id)) {
            $team = OperationTeam::find($well->team_id);
            $packageId = $well->request->equipment_package_id ?? $team?->equipment_package_id;
            if ($packageId) {
                $assignment = PackageAssignment::whereHas('package.department', fn ($q) => $q->where('code', 'WELL_TESTING')->where('is_active', true))->where('equipment_package_id', $packageId)->where('user_id', $user->id)->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->first();
                if (! $assignment) {
                    return false;
                }
                if ($well->supervisor_id == $user->id) {
                    return $assignment->job === 'supervisor';
                }

                return ($well->request->equipment_package_id || in_array($user->id, [$well->operator_id, $well->assistant_id])) && $assignment->job !== 'helper' && in_array($capability, $assignment->capabilities ?? ['view', 'record', 'simulate', 'prepare_report', 'compare']);
            }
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
