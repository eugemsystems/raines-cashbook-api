<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Settings\UpdateDarkLogoRequest;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class UpdateDarkLogoController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateDarkLogoRequest $request, SettingsService $settings): JsonResponse
    {
        $url = $settings->updateDarkLogo($request->file('logo'));

        return response()->json(['data' => ['logo_dark_url' => $url]]);
    }
}
