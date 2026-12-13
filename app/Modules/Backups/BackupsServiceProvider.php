<?php

namespace App\Modules\Backups;

use App\Models\Setting;
use App\Notifications\Ops\OpsAlertNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Throwable;

/**
 * Only registered by ModuleServiceProvider while the `backups` module
 * (config/modules.php) is switched on — its routes, schedule and failure
 * notifications run only then.
 */
class BackupsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/backups.php'));

        $this->applySettings();
        $this->scheduleTasks();
        $this->registerFailureNotifications();
    }

    private function applySettings(): void
    {
        try {
            $disk = Setting::get('backups.disk', 'local');
            $retentionDays = (int) Setting::get('backups.retention_days', '14');
        } catch (Throwable) {
            // Settings table not queryable yet (fresh install/RefreshDatabase
            // mid-test) — fall back to sane defaults rather than crashing boot.
            $disk = 'local';
            $retentionDays = 14;
        }

        config([
            'backup.backup.destination.disks' => [$disk],
            'backup.cleanup.default_strategy.keep_all_backups_for_days' => max(1, $retentionDays),
            'backup.monitor_backups.0.disks' => [$disk],
            'backup.monitor_backups.0.health_checks' => [
                MaximumAgeInDays::class => $this->staleAfterDays(),
            ],
            // We alert through OpsAlertNotification below instead — never
            // spatie's own mail-only notifications. Each notification
            // class's own `via()` unconditionally indexes this map by class
            // name with no fallback, so the key must still exist — just
            // pointed at zero channels — rather than emptying the whole
            // array, which throws "undefined array key" the moment any
            // backup event fires.
            'backup.notifications.notifications' => [
                BackupHasFailedNotification::class => [],
                UnhealthyBackupWasFoundNotification::class => [],
                CleanupHasFailedNotification::class => [],
                BackupWasSuccessfulNotification::class => [],
                HealthyBackupWasFoundNotification::class => [],
                CleanupWasSuccessfulNotification::class => [],
            ],
        ]);
    }

    private function staleAfterDays(): int
    {
        try {
            return Setting::get('backups.schedule', 'daily') === 'weekly' ? 8 : 2;
        } catch (Throwable) {
            return 2;
        }
    }

    private function scheduleTasks(): void
    {
        try {
            $isWeekly = Setting::get('backups.schedule', 'daily') === 'weekly';
        } catch (Throwable) {
            $isWeekly = false;
        }

        $backup = Schedule::command('backup:run')->onOneServer();
        $isWeekly ? $backup->weekly() : $backup->daily();

        Schedule::command('backup:clean')->daily()->onOneServer();
        Schedule::command('backup:monitor')->daily()->onOneServer();
    }

    private function registerFailureNotifications(): void
    {
        $notify = function (string $message): void {
            if (Setting::get('backups.notify_on_failure') !== '1') {
                return;
            }

            Notification::send(new AnonymousNotifiable, new OpsAlertNotification('Backup problem detected', [$message]));
        };

        Event::listen(BackupHasFailed::class, fn (BackupHasFailed $event) => $notify(
            'The backup failed: '.$event->exception->getMessage(),
        ));

        Event::listen(UnhealthyBackupWasFound::class, fn (UnhealthyBackupWasFound $event) => $notify(
            'The backup on disk "'.$event->diskName.'" is unhealthy: '
                .$event->failureMessages->pluck('message')->implode('; '),
        ));
    }
}
