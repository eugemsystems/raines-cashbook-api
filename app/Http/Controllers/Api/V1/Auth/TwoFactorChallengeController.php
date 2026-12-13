<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithSessionOrToken;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

class TwoFactorChallengeController extends Controller
{
    use RespondsWithSessionOrToken;

    /**
     * Handle the incoming request.
     *
     * Completes the challenge LoginController started (Section 2's login
     * endpoint stashes `login.id`/`login.remember` in the session for
     * exactly this). Reuses Fortify's own TwoFactorLoginRequest headlessly —
     * it already contains the code/recovery-code verification logic and
     * isn't tied to Fortify's own routes.
     */
    public function __invoke(TwoFactorLoginRequest $request): JsonResponse
    {
        // The session-based challenge (Section 2's login flow stashes it
        // there) has no bearer-token equivalent yet — fail cleanly instead
        // of letting the session-dependent code below throw.
        if (! $request->hasSession() || ! $request->session()->has('login.id')) {
            throw ValidationException::withMessages([
                'code' => [__('No two factor challenge is in progress.')],
            ]);
        }

        $user = $request->challengedUser();

        if ($code = $request->validRecoveryCode()) {
            $user->replaceRecoveryCode($code);
        } elseif (! $request->hasValidCode()) {
            event(new TwoFactorAuthenticationFailed($user));

            $key = $request->filled('recovery_code') ? 'recovery_code' : 'code';

            throw ValidationException::withMessages([
                $key => [__('The provided two factor :type was invalid.', ['type' => $key === 'code' ? 'authentication code' : 'recovery code'])],
            ]);
        }

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        return $this->respondWithSessionOrToken($request, $user, $request->remember());
    }
}
