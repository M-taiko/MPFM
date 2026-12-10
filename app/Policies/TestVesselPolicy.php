<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\TestVessel;
use App\Models\User;

class TestVesselPolicy
{
    /**
     * Determine whether the user can view any test vessels.
     */
    public function viewAny(User $user): bool
    {
        return ($user->departmentCan('WELL_TESTING') || $user->departmentCan('MPFM') || $user->departmentCan('WIRELINE') || $user->departmentCan('WELL_INTEGRITY')) || $user->hasAnyRole(['admin', 'job_officer', 'surveillance_supervisor', 'mpfm_operator', 'department_manager']);
    }

    /**
     * Determine whether the user can view the test vessel.
     */
    public function view(User $user, TestVessel $testVessel): bool
    {
        if (config('packages.enabled') && $testVessel->department_id) {
            if ($user->isStrictAdmin()) {
                return true;
            }
            $code = Department::find($testVessel->department_id)?->code;

            return $code && $user->departmentCan($code);
        }

        return ($user->departmentCan('WELL_TESTING') || $user->departmentCan('MPFM') || $user->departmentCan('WIRELINE') || $user->departmentCan('WELL_INTEGRITY')) || $user->hasAnyRole(['admin', 'job_officer', 'surveillance_supervisor', 'mpfm_operator', 'department_manager']);
    }

    /**
     * Determine whether the user can create test vessels.
     */
    public function create(User $user): bool
    {
        return ($user->supervises('WELL_TESTING') || $user->supervises('MPFM') || $user->supervises('WIRELINE') || $user->supervises('WELL_INTEGRITY')) || $user->hasAnyRole(['admin', 'job_officer', 'surveillance_supervisor']);
    }

    /**
     * Determine whether the user can update the test vessel.
     */
    public function update(User $user, TestVessel $testVessel): bool
    {
        if (config('packages.enabled') && $testVessel->department_id) {
            if ($user->isStrictAdmin()) {
                return true;
            }
            $code = Department::find($testVessel->department_id)?->code;

            return $code && $user->supervises($code);
        }

        return ($user->supervises('WELL_TESTING') || $user->supervises('MPFM') || $user->supervises('WIRELINE') || $user->supervises('WELL_INTEGRITY')) || $user->hasAnyRole(['admin', 'job_officer', 'surveillance_supervisor']);
    }

    /**
     * Determine whether the user can delete the test vessel.
     */
    public function delete(User $user, TestVessel $testVessel): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the test vessel.
     */
    public function forceDelete(User $user, TestVessel $testVessel): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the test vessel.
     */
    public function restore(User $user, TestVessel $testVessel): bool
    {
        return $user->hasRole('admin');
    }
}
