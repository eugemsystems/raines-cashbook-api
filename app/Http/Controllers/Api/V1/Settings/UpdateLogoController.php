<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Settings\UpdateLogoRequest;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class UpdateLogoController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateLogoRequest $request, SettingsService $settings): JsonResponse
    {
        $url = $settings->updateLogo($request->file('logo'));

        return response()->json(['data' => ['logo_url' => $url]]);
    }
}
