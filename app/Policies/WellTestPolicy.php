<?php

namespace App\Policies;

use App\Models\MPFMTest;
use App\Models\User;
use App\Models\WellTest;
use Illuminate\Support\Facades\Gate;

class WellTestPolicy
{
    public function viewAny(User $user): bool { return Gate::forUser($user)->allows('viewAny', MPFMTest::class); }
    public function view(User $user, WellTest $test): bool { return $this->viewAny($user) && WellTest::accessibleTo($user)->whereKey($test->id)->exists(); }
    public function create(User $user): bool { return $user->hasAnyRole(['admin', 'mpfm_supervisor']); }
    public function update(User $user, WellTest $test): bool { return $this->create($user); }
    public function delete(User $user, WellTest $test): bool { return $this->create($user); }
}
