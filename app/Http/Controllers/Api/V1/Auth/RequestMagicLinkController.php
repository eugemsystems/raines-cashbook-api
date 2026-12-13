<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RequestMagicLinkRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class RequestMagicLinkController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Always responds the same way regardless of whether the email is
     * registered (Section 6.9 — no account-enumeration via this endpoint).
     */
    public function __invoke(RequestMagicLinkRequest $request, AuthService $authService): JsonResponse
    {
        $authService->sendMagicLink($request->string('email')->toString());

        return response()->json(['message' => 'If that account exists, a sign-in link has been sent.']);
    }
}
