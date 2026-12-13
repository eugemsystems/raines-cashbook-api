<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class DestroyRoleController extends Controller
{
    private const PROTECTED_ROLES = ['super-admin'];

    /**
     * Handle the incoming request.
     *
     * Deleting a role clears it from every user who has it (spatie cascades
     * the pivot rows) — it does not touch those users' direct permissions
     * or any other role they hold.
     */
    public function __invoke(Request $request, Role $role, AuditLogService $auditLog): Response
    {
        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => ["The {$role->name} role can't be deleted — Gate::before grants it an unconditional bypass everywhere."],
            ]);
        }

        $auditLog->record('admin.role.deleted', $request->user(), null, [
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->all(),
        ], $request->ip());

        $role->delete();

        return response()->noContent();
    }
}
