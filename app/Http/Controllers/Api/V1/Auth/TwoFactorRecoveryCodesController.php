<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorRecoveryCodesController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, TwoFactorAuthenticationService $twoFactor): JsonResponse
    {
        return response()->json($twoFactor->recoveryCodes($request->user()));
    }
}
