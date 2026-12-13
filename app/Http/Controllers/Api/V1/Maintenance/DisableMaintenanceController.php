<?php

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class DisableMaintenanceController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, AuditLogService $auditLog): JsonResponse
    {
        Artisan::call('up');

        $auditLog->record('admin.maintenance.disabled', $request->user());

        return response()->json(['message' => 'Maintenance mode is now off.', 'data' => ['active' => false]]);
    }
}
