<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class DeleteDarkLogoController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(SettingsService $settings): JsonResponse
    {
        $settings->resetDarkLogo();

        return response()->json(['message' => 'Dark logo reset.']);
    }
}
