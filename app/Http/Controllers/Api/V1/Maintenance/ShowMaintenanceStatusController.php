<?php

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;

class ShowMaintenanceStatusController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'active' => App::isDownForMaintenance(),
                'message' => Setting::get('maintenance.message'),
                'eta' => Setting::get('maintenance.eta'),
                'has_bypass_secret' => filled(Setting::get('maintenance.bypass_secret')),
            ],
        ]);
    }
}
