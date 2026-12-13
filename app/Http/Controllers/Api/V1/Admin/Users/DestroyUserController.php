<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class DestroyUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Triggers the account lifecycle's soft-delete path (Section 6.4) —
     * the same one a user's own DELETE /api/v1/account follows (Section
     * 2 — one implementation) — rather than an immediate hard delete. The
     * scheduled accounts:purge-deactivated command hard-deletes accounts
     * left in this status past the configured grace period.
     */
    public function __invoke(Request $request, User $user, UserLifecycleService $lifecycle, AuditLogService $auditLog): Response
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['Use your own account settings to delete your account.'],
            ]);
        }

        if ($user->hasRole('super-admin') && ! User::role('super-admin')->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'user' => ['At least one super-admin must remain — assign another user before deleting this one.'],
            ]);
        }

        $lifecycle->deactivate($user);

        $auditLog->record('admin.user.deleted', $request->user(), $user, ipAddress: $request->ip());

        return response()->noContent();
    }
}
