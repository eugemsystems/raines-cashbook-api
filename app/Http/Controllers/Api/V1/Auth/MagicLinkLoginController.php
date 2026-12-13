<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MagicLinkLoginController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Visited directly (the link emailed to the user), so it redirects for a
     * browser request and returns JSON for anything that asks for it —
     * mirroring VerifyEmailController's own dual behavior, for the same
     * reason (see routes/auth.php: no Referer, no Sanctum-recognized
     * session, so this has to live under `web`, not `api`).
     */
    public function __invoke(Request $request, AuthService $authService, int $id, string $token): JsonResponse|RedirectResponse
    {
        $user = $authService->completeMagicLink($id, $token);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        if ($request->wantsJson()) {
            return response()->json(['data' => new UserResource($user)]);
        }

        return redirect()->intended(config('fortify.home'));
    }
}
