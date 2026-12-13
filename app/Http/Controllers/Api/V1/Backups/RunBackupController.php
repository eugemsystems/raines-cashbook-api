<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class RunBackupController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, AuditLogService $auditLog): JsonResponse
    {
        Artisan::call('backup:run');

        $auditLog->record('admin.backups.run', $request->user());

        return response()->json(['message' => 'Backup started.']);
    }
}
