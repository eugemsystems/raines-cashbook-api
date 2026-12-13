<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Settings\UpdateRoleLayoutsRequest;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

class UpdateRoleLayoutsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateRoleLayoutsRequest $request, SettingsService $settings): JsonResponse
    {
        $settings->updateRoleLayoutDefaults($request->validated('layouts'));

        return response()->json(['data' => $settings->roleLayoutDefaults()]);
    }
}
