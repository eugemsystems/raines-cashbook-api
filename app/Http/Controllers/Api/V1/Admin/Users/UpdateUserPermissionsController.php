<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\UpdateUserPermissionsRequest;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\GrantGuard;
use Illuminate\Http\JsonResponse;

class UpdateUserPermissionsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Direct permissions (Section 6.3) — on top of whatever a user's roles
     * already grant, not a replacement for them. Nobody can
     * grant a permission they don't natively hold themselves (see GrantGuard).
     */
    public function __invoke(UpdateUserPermissionsRequest $request, User $user, AuditLogService $auditLog, GrantGuard $grantGuard): JsonResponse
    {
        $permissions = $request->array('permissions');
        $previous = $user->getDirectPermissions()->pluck('name')->all();

        $grantGuard->assertMayGrantPermissions($request->user(), array_values(array_diff($permissions, $previous)), 'permissions');

        $user->syncPermissions($permissions);

        $auditLog->record('admin.user.permissions_updated', $request->user(), $user, [
            'from' => $previous,
            'to' => $permissions,
        ], $request->ip());

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }
}
