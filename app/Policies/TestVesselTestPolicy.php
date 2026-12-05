<?php

namespace App\Policies;

use App\Models\TestVesselTest;
use App\Models\User;
use App\Services\OperationsAccess;

class TestVesselTestPolicy
{
    /**
     * Determine whether the user can view any test vessel tests.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(config('well_testing.viewer_roles')) || $user->departmentCan('WELL_TESTING') || $user->hasAnyRole(['admin', 'job_officer', 'surveillance_supervisor', 'mpfm_operator', 'operator', 'department_manager']);
    }

    /**
     * Determine whether the user can view the test vessel test.
     */
    public function view(User $user, TestVesselTest $tvTest): bool
    {
        return TestVesselTest::visibleTo($user)->whereKey($tvTest->id)->exists();
    }

    /**
     * Determine whether the user can create test vessel tests.
     */
    public function create(User $user): bool
    {
        return $user->departmentCan('WELL_TESTING', 'prepare_report') || ($user->hasRole('admin') || $user->can('record_live_well_tests'));
    }

    /**
     * Determine whether the user can update the test vessel test.
     */
    public function review(User $user, TestVesselTest $tvTest): bool
    {
        return $tvTest->status === 'submitted' && (int) $tvTest->user_id !== (int) $user->id
            && ($user->supervises('WELL_TESTING') || $user->hasRole(['admin', 'job_officer', 'surveillance_supervisor']))
            && $this->view($user, $tvTest);
    }

    public function update(User $user, TestVesselTest $tvTest): bool
    {
        if ($tvTest->requestWell?->supervisor_id && ! app(OperationsAccess::class)->execute($user, $tvTest->requestWell, 'prepare_report')) {
            return false;
        }

        if (! $this->view($user, $tvTest)) {
            return false;
        }

        return in_array($tvTest->status, ['draft', 'rejected'], true)
            && (($tvTest->requestWell && app(OperationsAccess::class)->execute($user, $tvTest->requestWell, 'prepare_report')) || $user->hasAnyRole(['admin', 'surveillance_supervisor', 'mpfm_operator', 'operator']) || $user->id === $tvTest->user_id);
    }

    /**
     * Determine whether the user can delete the test vessel test.
     */
    public function delete(User $user, TestVesselTest $tvTest): bool
    {
        return in_array($tvTest->status, ['draft', 'rejected'], true)
            && ($user->hasAnyRole(['admin', 'surveillance_supervisor']) || $user->id === $tvTest->user_id);
    }

    /**
     * Determine whether the user can permanently delete the test vessel test.
     */
    public function forceDelete(User $user, TestVesselTest $tvTest): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the test vessel test.
     */
    public function restore(User $user, TestVesselTest $tvTest): bool
    {
        return $user->hasRole('admin');
    }
}
