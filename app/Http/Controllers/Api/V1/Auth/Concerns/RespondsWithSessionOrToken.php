<?php

namespace App\Http\Controllers\Api\V1\Auth\Concerns;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\LoginNotificationService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The one conditional every /api/v1/auth/* endpoint that completes a login
 * shares (build plan, Section 2): a session cookie for stateful, same-site
 * requests (the React admin), a bearer token for everything else (Flutter,
 * third-party clients).
 */
trait RespondsWithSessionOrToken
{
    protected function respondWithSessionOrToken(Request $request, User $user, bool $remember = false): JsonResponse
    {
        if ($request->attributes->get('sanctum') === true) {
            // Not enforced here — EnforceConcurrentSessionLimit listens for
            // every `Auth::login()` call, including magic-link/social/
            // passkey logins that never go through this trait at all.
            $request->session()->regenerate();

            Auth::guard('web')->login($user, $remember);

            return response()->json(['data' => new UserResource($user)]);
        }

        app(LoginNotificationService::class)->notifyIfNewDevice($user, $request);
        app(SessionService::class)->enforceConcurrentLimit($user);

        $token = $user->createToken($request->userAgent() ?? 'api')->plainTextToken;

        return response()->json([
            'data' => new UserResource($user),
            'token' => $token,
        ]);
    }
}
