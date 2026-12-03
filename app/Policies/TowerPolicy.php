<?php

namespace App\Policies;

use App\Models\Tower;
use App\Models\User;

class TowerPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true; // Asset directory is available to every authenticated user.
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Tower $tower): bool
    {
        return true; // Asset directory is available to every authenticated user.
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canManageLocations() || $user->hasRole('mpfm_supervisor');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Tower $tower): bool
    {
        return $user->canManageLocations() || $user->hasRole('mpfm_supervisor');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Tower $tower): bool
    {
        return $user->canManageLocations();
    }
}
