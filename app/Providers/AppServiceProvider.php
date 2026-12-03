<?php

namespace App\Providers;

use App\Events\SLATriggered;
use App\Events\TaskStateChanged;
use App\Jobs\RefreshIntegrityAssessment;
use App\Listeners\NotifySLAOverdueListener;
use App\Listeners\NotifyStakeholders;
use App\Listeners\UpdateMonthlyPlanStatistics;
use App\Models\OilString;
use App\Models\WellheadCheckItem;
use App\Models\WellIntegrityAnnulusReading;
use App\Models\WellIntegrityTest;
use App\Services\MPFMCalculationService;
use App\Services\MPFMChartService;
use App\Services\MPFMParsingService;
use App\Services\MPFMPlanService;
use App\Services\TaskSLAService;
use App\Services\TaskStateService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register MPFM services
        $this->app->singleton(MPFMCalculationService::class, function ($app) {
            return new MPFMCalculationService;
        });

        $this->app->singleton(MPFMParsingService::class, function ($app) {
            return new MPFMParsingService;
        });

        $this->app->singleton(MPFMChartService::class, function ($app) {
            return new MPFMChartService;
        });

        $this->app->singleton(MPFMPlanService::class, function ($app) {
            return new MPFMPlanService;
        });

        // Register Task State Service
        $this->app->singleton(TaskStateService::class, function ($app) {
            return new TaskStateService;
        });

        // Register Task SLA Service
        $this->app->singleton(TaskSLAService::class, function ($app) {
            return new TaskSLAService;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by(hash('sha256', $email.'|'.$request->ip())),
                Limit::perMinute(60)->by($request->ip()),
            ];
        });
        foreach (['OilString', 'WellIntegrityProfile', 'WellIntegrityAnnulus', 'WellIntegrityAnnulusReading', 'WellBarrierElement', 'WellIntegrityAnomaly', 'WellIntegrityInspection', 'WellIntegrityTest', 'WellheadCheck', 'WellheadCheckItem'] as $model) {
            foreach (['saved', 'deleted'] as $event) {
                Event::listen('eloquent.'.$event.': App\\Models\\'.$model, function ($record) {
                    if (! config('operations.refresh_integrity', true) || ! Schema::hasTable('integrity_assessment_cache')) {
                        return;
                    }
                    $id = $record instanceof OilString ? $record->id : $record->oil_string_id;
                    if (! $id && $record instanceof WellIntegrityAnnulusReading) {
                        $id = $record->annulus?->oil_string_id;
                    }
                    if (! $id && $record instanceof WellIntegrityTest) {
                        $id = $record->element?->oil_string_id;
                    }
                    if (! $id && $record instanceof WellheadCheckItem) {
                        $id = $record->check?->oil_string_id;
                    }
                    if ($id) {
                        RefreshIntegrityAssessment::dispatch((int) $id)->afterCommit();
                    }
                });
            }
        }
        // PlanTask observer removed in Phase 2 (model deleted, replaced with unified Task model)

        // Register Event Listeners for TaskStateChanged
        Event::listen(TaskStateChanged::class, UpdateMonthlyPlanStatistics::class);
        Event::listen(TaskStateChanged::class, NotifyStakeholders::class);

        // Register Event Listener for SLATriggered
        Event::listen(
            SLATriggered::class,
            NotifySLAOverdueListener::class
        );
    }
}
