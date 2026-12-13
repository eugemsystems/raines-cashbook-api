<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\PermissionRegistry;
use Illuminate\Http\JsonResponse;

class ListPermissionsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The full system permission registry (config/permissions.php),
     * grouped by module for the admin UI — read-only, since permissions
     * are never created through this API (Section 6.3), only assigned to
     * a role or a user.
     */
    public function __invoke(PermissionRegistry $registry): JsonResponse
    {
        return response()->json(['data' => $registry->enabledGroups()]);
    }
}
