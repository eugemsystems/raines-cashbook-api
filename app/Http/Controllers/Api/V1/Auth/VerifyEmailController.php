<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\VerifyEmailRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Visited directly (the link emailed to the user), so it redirects for a
     * browser request and returns JSON for anything that asks for it —
     * mirroring the (now-unused) Fortify route's own behavior.
     */
    public function __invoke(VerifyEmailRequest $request, AuthService $authService): JsonResponse|RedirectResponse
    {
        $user = $request->target();

        $authService->verifyEmail($user);

        if ($request->wantsJson()) {
            return response()->json(['data' => new UserResource($user->fresh())]);
        }

        $site = rtrim((string) config('platform.client_url'), '/');

        if ($request->user() === null && $site !== '') {
            return redirect()->away($site.'/login?verified=1');
        }

        return redirect(config('fortify.home').'?verified=1');
    }
}
