<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class ResetPasswordController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(ResetPasswordRequest $request, AuthService $authService): JsonResponse
    {
        $authService->resetPassword($request->only(['token', 'email', 'password', 'password_confirmation']));

        return response()->json(['message' => trans('passwords.reset')]);
    }
}
