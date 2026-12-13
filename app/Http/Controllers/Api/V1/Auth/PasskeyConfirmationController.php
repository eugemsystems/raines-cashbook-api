<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Store as SessionStore;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;

class PasskeyConfirmationController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Stamps the same `auth.password_confirmed_at` session key
     * ConfirmPasswordController does — a passkey confirmation satisfies the
     * same step-up gate a typed password would.
     */
    public function __invoke(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey confirmation requires a browser session.');

        $verify($request->credential(), $request->verificationOptions(), $request->user());

        /** @var SessionStore $session */
        $session = $request->session();
        $session->passwordConfirmed();

        return response()->json(['redirect' => redirect()->intended()->getTargetUrl()]);
    }
}
