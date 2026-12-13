<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Support\WebAuthn;

class PasskeyRegistrationOptionsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey registration requires a browser session.');

        $options = $generate($request->user());

        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }
}
