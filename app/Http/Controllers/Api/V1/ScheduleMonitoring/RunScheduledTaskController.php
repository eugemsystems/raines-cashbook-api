<?php

namespace App\Http\Controllers\Api\V1\ScheduleMonitoring;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

class RunScheduledTaskController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Only ever runs a command already registered in this app's own Artisan
     * kernel — `name` comes from the monitored_scheduled_tasks row, itself
     * only ever populated by `schedule-monitor:sync` reading the app's real
     * Schedule::command() calls, never from request input.
     */
    public function __invoke(Request $request, MonitoredScheduledTask $task, AuditLogService $auditLog): JsonResponse
    {
        $signature = strtok($task->name, ' ');

        abort_unless($signature !== false && array_key_exists($signature, Artisan::all()), 422, "\"{$task->name}\" isn't a runnable Artisan command.");

        $startedAt = now();
        $exitCode = Artisan::call($task->name);

        // Artisan::call() bypasses the scheduler entirely, so none of
        // MonitoredScheduledTask's usual ScheduledTaskStarting/Finished
        // listeners fire for it — updated here instead, so a manual run
        // clears the task's overdue flag exactly like a real scheduled one.
        $task->update([
            'last_started_at' => $startedAt,
            ($exitCode === 0 ? 'last_finished_at' : 'last_failed_at') => now(),
        ]);

        $auditLog->record('admin.scheduled_tasks.run', $request->user(), null, ['task' => $task->name, 'exit_code' => $exitCode]);

        return response()->json([
            'message' => "Ran \"{$task->name}\".",
            'output' => Artisan::output(),
        ]);
    }
}
