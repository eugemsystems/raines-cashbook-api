<?php

namespace App\Http\Controllers\Api\V1\Monitoring;

use App\Http\Controllers\Controller;
use App\Services\LogViewerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListLogEntriesController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * `search` narrows to the entries behind one recorded exception (the
     * admin page passes the exception's class name when a row is opened);
     * omitted, it returns the most recent entries across every log file.
     */
    public function __invoke(Request $request, LogViewerService $logs): JsonResponse
    {
        $search = $request->string('search')->trim()->toString();
        $limit = min($request->integer('limit', 100), 200);

        return response()->json([
            'data' => $search !== '' ? $logs->search($search, $limit) : $logs->recent($limit),
        ]);
    }
}
