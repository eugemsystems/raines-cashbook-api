<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\ModuleManager;
use Illuminate\Http\JsonResponse;

class ListModulesController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(ModuleManager $modules): JsonResponse
    {
        $data = [];

        foreach ($modules->all() as $key => $module) {
            $data[] = [
                'key' => $key,
                'label' => $module['label'],
                'description' => $module['description'],
                'always_on' => $module['always_on'],
                'enabled' => $module['enabled'],
            ];
        }

        return response()->json(['data' => $data]);
    }
}
