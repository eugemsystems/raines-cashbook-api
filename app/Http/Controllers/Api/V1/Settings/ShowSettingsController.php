<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowSettingsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, SettingsService $settings): JsonResponse
    {
        $groups = $settings->systemSettings($request->user());

        // Someone with no settings permission at all gets a 403, not an empty page.
        abort_if($groups === [], 403);

        return response()->json(['data' => $groups]);
    }
}
