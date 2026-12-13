<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestoreRoleController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The role's permission grants and user assignments were never removed
     * when it was trashed (they just stopped applying), so restoring it
     * re-activates them all exactly as they were.
     */
    public function __invoke(Request $request, Role $role, AuditLogService $auditLog): JsonResponse
    {
        $role->restore();

        $auditLog->record('admin.role.restored', $request->user(), null, [
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->all(),
        ], $request->ip());

        \App\Services\Businesses\TeamRoles::forget();

        return response()->json(['data' => ['id' => $role->id, 'name' => $role->name]]);
    }
}
