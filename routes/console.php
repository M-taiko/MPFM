<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Laravel 11 uses this schedule; the legacy app/Console/Kernel is not bound.
if (config('sla.enabled')) {
    Schedule::command('sla:check')
        ->cron(config('sla.check_interval', '*/15 * * * *'))
        ->name('Check Task SLAs')
        ->withoutOverlapping((int) config('sla.command_timeout_minutes', 5));
}

Schedule::command('integrity:refresh')->hourly()->withoutOverlapping(30);
Schedule::call(fn () => Cache::put('operations.scheduler_heartbeat', now()->toIso8601String(), now()->addDays(2)))->everyMinute()->name('scheduler-heartbeat')->withoutOverlapping();

Schedule::command('operations:backup')->dailyAt('02:00')->withoutOverlapping(60);

\Illuminate\Support\Facades\Schedule::command('imports:prune')->dailyAt('03:00')->withoutOverlapping(30);
