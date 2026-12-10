<?php

namespace App\Policies;

use App\Domains\WellTesting\Services\PackageTestContext;
use App\Models\Department;
use App\Models\TVTestRequest;
use App\Models\User;
use App\Services\CoordinationAccess;
use App\Services\OperationsAccess;

class TVTestRequestPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return app(PackageTestContext::class)->canCreate($user) || app(CoordinationAccess::class)->coordinates($user, (int) Department::where('code', 'WELL_TESTING')->value('id')) || $user->departmentCan('WELL_TESTING') || $user->hasAnyRole(config('well_testing.viewer_roles'))
            || $user->hasAnyRole(['mpfm_operator', 'operator'])
            || $user->can('view_live_well_tests') || $user->can('record_live_well_tests');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TVTestRequest $tvTestRequest): bool
    {
        return TVTestRequest::visibleToUser($user)->whereKey($tvTestRequest->id)->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return app(PackageTestContext::class)->canCreate($user) || $user->supervises('WELL_TESTING') || $user->hasRole(['admin', 'job_officer', 'surveillance_supervisor']);
    }

    /**
     * Determine whether the user can start a test for this request.
     */
    public function startTest(User $user, TVTestRequest $tvTestRequest): bool
    {
        return $this->recordReadings($user, $tvTestRequest);
    }

    public function recordReadings(User $user, TVTestRequest $tvTestRequest): bool
    {
        if ($tvTestRequest->wells()->whereNotNull('supervisor_id')->exists()) {
            return $tvTestRequest->wells()->get()->contains(fn ($well) => app(OperationsAccess::class)->execute($user, $well));
        }

        return $user->hasRole('admin') || $user->can('record_live_well_tests');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TVTestRequest $tvTestRequest): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can force delete the model.
     */
    public function forceDelete(User $user, TVTestRequest $tvTestRequest): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TVTestRequest $tvTestRequest): bool
    {
        return $user->hasRole('admin');
    }
}
