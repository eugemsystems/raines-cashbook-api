<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Notifications\Security\AccountStatusChanged;
use App\Services\AuditLogService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SuspendUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Suspension is a soft lock (Section 6.4) — it blocks new sign-ins via
     * UserStatus::canSignIn(), but deliberately leaves existing sessions and
     * tokens alone, unlike a hard block.
     */
    public function __invoke(Request $request, User $user, AuditLogService $auditLog): JsonResponse
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot suspend your own account.'],
            ]);
        }

        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $user->notify(new AccountStatusChanged(UserStatus::Suspended));

        $auditLog->record('admin.user.suspended', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
