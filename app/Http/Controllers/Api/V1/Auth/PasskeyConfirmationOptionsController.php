<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;

class PasskeyConfirmationOptionsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey confirmation requires a browser session.');

        $options = $generate($request->user());

        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }
}
