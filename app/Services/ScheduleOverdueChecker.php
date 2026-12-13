<?php

namespace App\Services;

use App\Models\Setting;
use App\Notifications\Ops\OpsAlertNotification;
use Cron\CronExpression;
use Exception;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * Whether a monitored task's cron expression says it should have run again
 * by now, past its configured grace period — computed live from
 * `cron_expression` + `last_finished_at`, not from a scheduled check, so an
 * admin loading the Scheduled Tasks page still sees an accurate overdue flag
 * even if the server's own cron has died entirely (the one failure mode
 * nothing else on the page can detect any other way). The periodic
 * notification below still needs Laravel's scheduler to be alive to fire —
 * it catches an individual task silently failing to run, not "cron itself
 * died", which by definition nothing running inside that same cron can.
 */
class ScheduleOverdueChecker
{
    /**
     * @return list<array{task: MonitoredScheduledTask, expected_at: ?Carbon, overdue: bool}>
     */
    public function annotatedTasks(): array
    {
        return array_values(MonitoredScheduledTask::query()->orderBy('name')->get()
            ->map(fn (MonitoredScheduledTask $task): array => [
                'task' => $task,
                'expected_at' => $this->expectedAt($task),
                'overdue' => $this->isOverdue($task),
            ])
            ->all());
    }

    public function isOverdue(MonitoredScheduledTask $task): bool
    {
        $expectedBy = $this->expectedAt($task);

        if ($expectedBy === null) {
            return false;
        }

        $lastRan = $task->last_finished_at ?? $task->last_started_at;

        return $lastRan === null || $lastRan->isBefore($expectedBy);
    }

    /**
     * The most recent time this task's cron should have fired, looking back
     * from `grace_time_in_minutes` ago rather than from right now — for an
     * every-minute cron that always has a "most recent occurrence" a few
     * seconds away, anchoring to now would never let the grace period matter.
     */
    private function expectedAt(MonitoredScheduledTask $task): ?Carbon
    {
        try {
            $graceCutoff = now()->subMinutes($task->grace_time_in_minutes);

            return Carbon::instance((new CronExpression($task->cron_expression))->getPreviousRunDate($graceCutoff, 0, true));
        } catch (Exception) {
            return null;
        }
    }

    public function notifyOfOverdueTasks(): void
    {
        if (Setting::get('schedule-monitoring.notify_on_overdue') !== '1') {
            return;
        }

        $overdue = array_filter($this->annotatedTasks(), fn (array $row): bool => $row['overdue']);

        if ($overdue === []) {
            return;
        }

        $names = implode(', ', array_map(fn (array $row): string => $row['task']->name, $overdue));

        Notification::send(new AnonymousNotifiable, new OpsAlertNotification(
            'Scheduled task(s) overdue',
            ["These monitored tasks haven't run when expected: {$names}."],
        ));
    }
}
