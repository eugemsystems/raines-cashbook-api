<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;

class PasskeyLoginOptionsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Direct, headless reuse of laravel/passkeys' own Action (Section 2) —
     * only the route has moved, not the WebAuthn ceremony logic.
     */
    public function __invoke(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey login requires a browser session.');

        $options = $generate();

        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }
}
