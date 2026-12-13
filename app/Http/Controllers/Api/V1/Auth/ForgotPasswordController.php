<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;

class ForgotPasswordController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Always responds the same way regardless of whether the email is
     * registered (Section 6.9 — no account-enumeration via this endpoint).
     */
    public function __invoke(ForgotPasswordRequest $request, AuthService $authService): JsonResponse
    {
        if ($request->input('site') === 'customer') {
            Context::addHidden('password_reset_site', 'customer');
        }

        $authService->sendPasswordResetLink($request->string('email')->toString());

        return response()->json(['message' => trans('passwords.sent')]);
    }
}
