<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ConfirmPasswordRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

class ConfirmPasswordController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Stamps the session so the `password.confirm` / RequirePassword
     * middleware (still guarding settings/security, untouched) sees the
     * step-up as satisfied.
     */
    public function __invoke(ConfirmPasswordRequest $request, AuthService $authService): JsonResponse
    {
        if (! $authService->confirmPassword($request->user(), $request->string('password')->toString())) {
            throw ValidationException::withMessages([
                'password' => [__('The provided password was incorrect.')],
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->put('auth.password_confirmed_at', Date::now()->unix());
        }

        return response()->json([
            'confirmed' => true,
            'redirect' => $request->hasSession()
                ? redirect()->intended(config('fortify.home'))->getTargetUrl()
                : config('fortify.home'),
        ], 201);
    }
}
