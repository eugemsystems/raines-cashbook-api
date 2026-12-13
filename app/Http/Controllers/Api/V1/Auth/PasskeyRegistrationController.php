<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;

class PasskeyRegistrationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(PasskeyRegistrationRequest $request, StorePasskey $storePasskey): JsonResponse
    {
        abort_unless($request->hasSession(), 501, 'Passkey registration requires a browser session.');

        $passkey = $storePasskey(
            $request->user(),
            $request->string('name')->toString(),
            $request->credential(),
            $request->registrationOptions(),
        );

        return response()->json([
            'status' => 'passkey-registered',
            'id' => (string) $passkey->id,
            'name' => $passkey->name,
        ]);
    }
}
