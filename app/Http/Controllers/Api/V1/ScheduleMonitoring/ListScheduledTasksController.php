<?php

namespace App\Http\Controllers\Api\V1\ScheduleMonitoring;

use App\Http\Controllers\Controller;
use App\Services\ScheduleOverdueChecker;
use Illuminate\Http\JsonResponse;

class ListScheduledTasksController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(ScheduleOverdueChecker $checker): JsonResponse
    {
        $data = array_map(fn (array $row): array => [
            'id' => $row['task']->id,
            'name' => $row['task']->name,
            'cron_expression' => $row['task']->cron_expression,
            'last_started_at' => $row['task']->last_started_at?->toIso8601String(),
            'last_finished_at' => $row['task']->last_finished_at?->toIso8601String(),
            'last_failed_at' => $row['task']->last_failed_at?->toIso8601String(),
            'grace_time_in_minutes' => $row['task']->grace_time_in_minutes,
            'expected_at' => $row['expected_at']?->toIso8601String(),
            'overdue' => $row['overdue'],
        ], $checker->annotatedTasks());

        return response()->json(['data' => $data]);
    }
}
