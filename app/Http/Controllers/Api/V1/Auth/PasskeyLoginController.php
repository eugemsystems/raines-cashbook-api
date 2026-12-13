<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Passkeys;

class PasskeyLoginController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Reuses laravel/passkeys' own verification Action and FormRequest
     * headlessly (Section 2) — only the route moved. Always logs in via the
     * session-based `web` guard: passkeys are a browser/WebAuthn ceremony,
     * so there's no bearer-token equivalent to branch to.
     */
    public function __invoke(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey login requires a browser session.');

        $passkey = $verify($request->credential(), $request->verificationOptions());

        if (! Passkeys::allowsLogin($request, $passkey)) {
            throw InvalidPasskeyException::make('Unable to sign in with this account.');
        }

        Auth::guard('web')->login($passkey->user, $request->remember());

        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended('/dashboard')->getTargetUrl()]);
    }
}
