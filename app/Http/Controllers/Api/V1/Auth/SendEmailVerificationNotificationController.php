<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SendEmailVerificationNotificationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, AuthService $authService): JsonResponse
    {
        $sent = $authService->resendEmailVerificationNotification($request->user());

        return response()->json(['sent' => $sent]);
    }
}
