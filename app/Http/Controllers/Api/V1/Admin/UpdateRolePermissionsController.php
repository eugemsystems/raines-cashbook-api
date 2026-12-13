<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdateRolePermissionsRequest;
use App\Http\Resources\Api\V1\Admin\RoleResource;
use App\Models\Role;
use App\Services\AuditLogService;
use App\Services\GrantGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class UpdateRolePermissionsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateRolePermissionsRequest $request, Role $role, AuditLogService $auditLog, GrantGuard $grantGuard): JsonResponse
    {
        if ($role->name === 'super-admin') {
            throw ValidationException::withMessages([
                'permissions' => ['The super-admin role bypasses every permission check — there is nothing to assign to it.'],
            ]);
        }

        $permissions = $request->array('permissions');
        $previous = $role->permissions->pluck('name')->all();

        $grantGuard->assertMayGrantPermissions($request->user(), array_values(array_diff($permissions, $previous)), 'permissions');

        $role->syncPermissions($permissions);

        $auditLog->record('admin.role.permissions_updated', $request->user(), null, [
            'role' => $role->name,
            'from' => $previous,
            'to' => $permissions,
        ], $request->ip());

        \App\Services\Businesses\TeamRoles::forget();

        return response()->json(['data' => new RoleResource($role->fresh('permissions'))]);
    }
}
