<?php

namespace App\Providers;

use App\Domains\Task\Models\Task;
use App\Models\MPFMTest;
use App\Models\TestVessel;
use App\Models\TestVesselTest;
use App\Models\TVTestRequest;
use App\Models\WellStringRequirement;
use App\Models\WellTest;
use App\Policies\MPFMTestPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TestVesselPolicy;
use App\Policies\TestVesselTestPolicy;
use App\Policies\TVTestRequestPolicy;
use App\Policies\WellStringRequirementPolicy;
use App\Policies\WellTestPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        \App\Domains\MPFM\Models\MPFMTest::class => MPFMTestPolicy::class,
        WellTest::class => WellTestPolicy::class,
        MPFMTest::class => MPFMTestPolicy::class,
        WellStringRequirement::class => WellStringRequirementPolicy::class,
        Task::class => TaskPolicy::class,
        TestVessel::class => TestVesselPolicy::class,
        TestVesselTest::class => TestVesselTestPolicy::class,
        TVTestRequest::class => TVTestRequestPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Admin access gate - grants full system access
        Gate::define('admin-access', function ($user) {
            return $user && $user->isStrictAdmin();
        });

        // Gate for reviewing tests
        Gate::define('review-test', function ($user) {
            return $user && $user->hasPermissionTo('review-test');
        });

        // Before gate for admin bypass on all policies
        Gate::before(function ($user, $ability) {
            if ($user->isStrictAdmin()) {
                return true;
            }
        });
    }
}
