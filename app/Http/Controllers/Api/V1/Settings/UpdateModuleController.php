<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\ModuleManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UpdateModuleController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, string $module, ModuleManager $modules): JsonResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        $modules->setEnabled($module, (bool) $validated['enabled'], $request->user());

        return response()->json([
            'message' => ($validated['enabled'] ? 'Enabled ' : 'Disabled ').$modules->all()[$module]['label'].'.',
            'data' => ['key' => $module, 'enabled' => $modules->isEnabled($module)],
        ]);
    }
}
