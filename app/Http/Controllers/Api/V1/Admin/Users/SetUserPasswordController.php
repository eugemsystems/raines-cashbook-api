<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\SetUserPasswordRequest;
use App\Models\User;
use App\Notifications\Security\PasswordChanged;
use App\Services\AuditLogService;
use App\Services\SessionService;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class SetUserPasswordController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Sets the password directly — unlike "send reset link", the admin
     * chooses (and must pass on) the new password. Everything that makes
     * that safe happens here: the user is signed out everywhere, is told
     * their password changed, and the action is audit-logged (never the
     * password itself). Sensitive enough that the route also requires a
     * recently confirmed admin password.
     */
    public function __invoke(
        SetUserPasswordRequest $request,
        User $user,
        SessionService $sessions,
        AuditLogService $auditLog,
    ): Response {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['Use your own security settings to change your password.'],
            ]);
        }

        // Otherwise anyone holding this permission could take over a
        // super-admin account by setting its password.
        abort_if(
            $user->hasRole('super-admin') && ! $request->user()->hasRole('super-admin'),
            403,
            "Only a super-admin can set a super-admin's password.",
        );

        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        $sessions->revokeAll($user);

        $user->notify(new PasswordChanged('an administrator action', $request->ip(), now()->toImmutable()));

        $auditLog->record('admin.user.password_set', $request->user(), $user, ipAddress: $request->ip());

        return response()->noContent();
    }
}
