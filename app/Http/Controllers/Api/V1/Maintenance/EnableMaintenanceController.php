<?php

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class EnableMaintenanceController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Puts the whole application into maintenance mode with the branded
     * `errors::503` view (routes/maintenance.php excludes this module's own
     * routes from the block, so the toggle stays reachable to bring it back
     * up). The message and ETA aren't passed as CLI options — the view
     * reads them itself from Setting at the moment this baked-in HTML is
     * rendered, so re-run this action after editing them to pick up a change.
     */
    public function __invoke(Request $request, AuditLogService $auditLog): JsonResponse
    {
        Artisan::call('down', [
            '--render' => 'errors::503',
            '--secret' => Setting::get('maintenance.bypass_secret') ?: null,
        ]);

        $auditLog->record('admin.maintenance.enabled', $request->user());

        return response()->json(['message' => 'Maintenance mode is now on.', 'data' => ['active' => true]]);
    }
}
