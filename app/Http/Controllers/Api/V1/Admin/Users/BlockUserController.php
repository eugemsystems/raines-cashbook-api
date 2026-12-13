<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Notifications\Security\AccountStatusChanged;
use App\Services\AuditLogService;
use App\Services\SessionService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BlockUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * A hard lockout (Section 6.4) — unlike Suspend, every active session
     * and token is revoked immediately, not just future sign-ins blocked.
     * Reactivating a blocked account uses the same ReactivateUserController
     * as an unsuspend; there's nothing block-specific about coming back.
     */
    public function __invoke(Request $request, User $user, SessionService $sessions, AuditLogService $auditLog): JsonResponse
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot block your own account.'],
            ]);
        }

        $user->forceFill(['status' => UserStatus::Blocked])->save();

        $sessions->revokeAll($user);

        $user->notify(new AccountStatusChanged(UserStatus::Blocked));

        $auditLog->record('admin.user.blocked', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
