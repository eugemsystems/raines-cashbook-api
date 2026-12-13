<?php

namespace App\Http\Controllers\Api\V1\Monitoring;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\LogViewerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClearLogsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Clears both the raw log files and Pulse's own recorded exception rows
     * — leaving one but not the other would show a "recent exceptions" row
     * with nothing behind it, or vice versa.
     */
    public function __invoke(Request $request, LogViewerService $logs, AuditLogService $auditLog): JsonResponse
    {
        $logs->clear();

        foreach (['pulse_entries', 'pulse_aggregates'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('type', 'exception')->delete();
            }
        }

        $auditLog->record('admin.monitoring.logs_cleared', $request->user());

        return response()->json(['message' => 'Logs cleared.']);
    }
}
