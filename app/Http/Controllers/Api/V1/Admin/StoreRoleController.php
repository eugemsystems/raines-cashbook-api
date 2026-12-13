<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreRoleRequest;
use App\Http\Resources\Api\V1\Admin\RoleResource;
use App\Models\Role;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;

class StoreRoleController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Permissions themselves are never created here (config/permissions.php,
     * PermissionSeeder, is the only source) — only assigned to this new
     * role, optionally, at creation time.
     */
    public function __invoke(StoreRoleRequest $request, AuditLogService $auditLog): JsonResponse
    {
        // Explicit guard_name — without it, Role::create() resolves the
        // guard via config('auth.defaults.guard'), which `auth:sanctum`
        // rewrites to 'sanctum' for the rest of any authenticated request
        // (Laravel's Auth::shouldUse()). Every role/permission in this app
        // uses the 'web' guard; baking in 'sanctum' here would silently
        // create a role that can never be found by name again.
        $role = Role::create(['name' => $request->string('name')->toString(), 'guard_name' => 'web']);

        $permissions = $request->array('permissions');

        if ($permissions !== []) {
            $role->syncPermissions($permissions);
        }

        $auditLog->record('admin.role.created', $request->user(), null, [
            'name' => $role->name,
            'permissions' => $permissions,
        ], $request->ip());

        \App\Services\Businesses\TeamRoles::forget();

        return response()->json(['data' => new RoleResource($role->load('permissions'))], 201);
    }
}
