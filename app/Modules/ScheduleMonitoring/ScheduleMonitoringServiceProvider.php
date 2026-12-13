<?php

namespace App\Modules\ScheduleMonitoring;

use App\Services\ScheduleOverdueChecker;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `schedule-monitoring`
 * module (config/modules.php) is switched on — its routes, sync and
 * overdue-check run only then. Monitors every `Schedule::command()` in the
 * app automatically (spatie/laravel-schedule-monitor's own default), from
 * every module, not just this one.
 */
class ScheduleMonitoringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/schedule-monitoring.php'));

        // Picks up any Schedule::command() added or removed anywhere in the
        // app (including other modules) without manual intervention.
        Schedule::command('schedule-monitor:sync')->daily()->onOneServer();

        Schedule::call(fn () => app(ScheduleOverdueChecker::class)->notifyOfOverdueTasks())
            ->everyFiveMinutes()
            ->name('schedule-monitoring-overdue-check')
            ->onOneServer();
    }
}
