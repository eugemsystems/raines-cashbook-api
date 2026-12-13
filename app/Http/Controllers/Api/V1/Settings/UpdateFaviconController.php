<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Settings\UpdateFaviconRequest;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class UpdateFaviconController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateFaviconRequest $request, SettingsService $settings): JsonResponse
    {
        $url = $settings->updateFavicon($request->file('favicon'));

        return response()->json(['data' => ['favicon_url' => $url]]);
    }
}
