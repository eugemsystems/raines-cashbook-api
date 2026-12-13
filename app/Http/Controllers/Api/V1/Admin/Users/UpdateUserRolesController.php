<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\UpdateUserRolesRequest;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\GrantGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class UpdateUserRolesController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateUserRolesRequest $request, User $user, AuditLogService $auditLog, GrantGuard $grantGuard): JsonResponse
    {
        $roles = $request->array('roles');
        $previousRoles = $user->getRoleNames()->all();

        // Only a super-admin may grant or revoke super-admin — otherwise anyone
        // holding core.users.manage_roles could promote themselves past every check.
        if (in_array('super-admin', array_merge($roles, $previousRoles), true)
            && in_array('super-admin', $roles, true) !== in_array('super-admin', $previousRoles, true)
            && ! $request->user()->hasRole('super-admin')) {
            throw ValidationException::withMessages([
                'roles' => ['Only a super-admin can grant or remove the super-admin role.'],
            ]);
        }

        if ($user->hasRole('super-admin') && ! in_array('super-admin', $roles, true)) {
            $this->guardLastSuperAdmin($user);
        }

        $grantGuard->assertMayGrantRoles($request->user(), array_values(array_diff($roles, $previousRoles)));

        $user->syncRoles($roles);

        $auditLog->record('admin.user.roles_updated', $request->user(), $user, [
            'from' => $previousRoles,
            'to' => $roles,
        ], $request->ip());

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    /**
     * The system must always have at least one super-admin — refuse to
     * strip the role from the last one standing.
     */
    private function guardLastSuperAdmin(User $user): void
    {
        $remaining = User::role('super-admin')->where('id', '!=', $user->id)->exists();

        if (! $remaining) {
            throw ValidationException::withMessages([
                'roles' => ['At least one super-admin must remain — assign another user before removing this one.'],
            ]);
        }
    }
}
