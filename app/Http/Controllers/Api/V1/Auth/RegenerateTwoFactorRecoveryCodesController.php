<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RegenerateTwoFactorRecoveryCodesController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, TwoFactorAuthenticationService $twoFactor): Response
    {
        $twoFactor->generateNewRecoveryCodes($request->user());

        return response()->noContent();
    }
}
