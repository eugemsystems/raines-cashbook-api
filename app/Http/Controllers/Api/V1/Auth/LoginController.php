<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\TwoFactorAuthenticationRequired;
use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithSessionOrToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
    use RespondsWithSessionOrToken;

    /**
     * Handle the incoming request.
     *
     * One endpoint for React and Flutter alike (build plan, Section 2): a
     * session cookie is established for stateful (same-site, Sanctum
     * recognized) requests, everything else gets a bearer token.
     */
    public function __invoke(LoginRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $user = $authService->attempt($request->string('email')->toString(), $request->string('password')->toString());
        } catch (TwoFactorAuthenticationRequired $e) {
            if ($request->hasSession()) {
                $request->session()->put([
                    'login.id' => $e->user->getKey(),
                    'login.remember' => $request->boolean('remember'),
                ]);
            }

            return response()->json(['two_factor' => true]);
        }

        return $this->respondWithSessionOrToken($request, $user, $request->boolean('remember'));
    }
}
