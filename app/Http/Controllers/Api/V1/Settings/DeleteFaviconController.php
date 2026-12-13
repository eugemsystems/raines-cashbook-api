<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class DeleteFaviconController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(SettingsService $settings): JsonResponse
    {
        $settings->resetFavicon();

        return response()->json(['message' => 'Favicon reset.']);
    }
}
