<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorSecretKeyController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, TwoFactorAuthenticationService $twoFactor): JsonResponse
    {
        $secretKey = $twoFactor->secretKey($request->user());

        if ($secretKey === null) {
            abort(404, 'Two factor authentication has not been enabled.');
        }

        return response()->json(['secretKey' => $secretKey]);
    }
}
