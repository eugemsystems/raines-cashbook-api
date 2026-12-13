<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class DisableUserTwoFactorController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The helpdesk "clear 2FA" flow (Section 6.5) — step-up-gated for the
     * *admin* performing it (see the api.password.confirm route middleware),
     * not for the target user, since it's the admin's authority being used
     * to bypass the target's own second factor.
     */
    public function __invoke(Request $request, User $user, TwoFactorAuthenticationService $twoFactor, AuditLogService $auditLog): Response
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['Use your own security settings to disable your two-factor authentication.'],
            ]);
        }

        $twoFactor->disable($user);

        $auditLog->record('admin.user.two_factor_disabled', $request->user(), $user, ipAddress: $request->ip());

        return response()->noContent();
    }
}
