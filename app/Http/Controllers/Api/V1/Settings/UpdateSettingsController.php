<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Settings\UpdateSettingsRequest;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class UpdateSettingsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateSettingsRequest $request, SettingsService $settings): JsonResponse
    {
        $settings->assertMayUpdate($request->validated(), $request->user());
        $settings->updateSettings($request->validated(), $request->user());

        return response()->json(['data' => $settings->systemSettings($request->user())]);
    }
}
