<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;

class PasskeyDestroyController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, Passkey $passkey, DeletePasskey $deletePasskey): JsonResponse
    {
        $user = $request->user();

        abort_unless($passkey->user_id === $user->getKey(), 403);

        $deletePasskey($user, $passkey);

        return response()->json(['status' => 'passkey-deleted']);
    }
}
