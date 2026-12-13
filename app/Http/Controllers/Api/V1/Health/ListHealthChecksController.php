<?php

namespace App\Http\Controllers\Api\V1\Health;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Spatie\Health\ResultStores\ResultStore;

class ListHealthChecksController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The full, per-check breakdown for the admin "System Health" page —
     * the public endpoint (ShowHealthStatusController) only ever returns
     * the overall pass/fail, never this level of detail.
     */
    public function __invoke(ResultStore $resultStore): JsonResponse
    {
        $results = $resultStore->latestResults();

        return response()->json([
            'data' => [
                'finished_at' => $results?->finishedAt?->format(DATE_ATOM),
                'ok' => $results?->allChecksOk() ?? true,
                'checks' => $results
                    ? $results->storedCheckResults->values()->map(fn ($check) => [
                        'name' => $check->name,
                        'label' => $check->label,
                        'status' => $check->status,
                        'summary' => $check->shortSummary,
                        'notification_message' => $check->notificationMessage,
                        'meta' => $check->meta,
                    ])->all()
                    : [],
            ],
        ]);
    }
}
