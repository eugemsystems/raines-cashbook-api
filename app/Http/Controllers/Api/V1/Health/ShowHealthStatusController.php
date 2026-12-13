<?php

namespace App\Http\Controllers\Api\V1\Health;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Spatie\Health\ResultStores\ResultStore;

class ShowHealthStatusController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The raw endpoint external uptime monitors hit directly (routes/health.php,
     * gated by EnsureHealthEndpointAccessible rather than any permission — an
     * outside monitor can't authenticate, and an admin can require a
     * signed-in session instead via `health.public_endpoint`). Deliberately
     * thin: just an overall status and a 200/503, no per-check detail.
     */
    public function __invoke(ResultStore $resultStore): JsonResponse
    {
        $results = $resultStore->latestResults();
        $ok = $results?->allChecksOk() ?? true;

        return response()->json([
            'status' => $ok ? 'ok' : 'failed',
            'finished_at' => $results?->finishedAt?->format(DATE_ATOM),
        ], $ok ? 200 : 503);
    }
}
