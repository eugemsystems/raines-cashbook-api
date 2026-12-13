<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\SocialAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialCallbackController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The provider redirects the browser straight here, so — like
     * SocialRedirectController — this has to live under `web`, sharing the
     * same session Socialite stashed its `state` value in.
     */
    public function __invoke(Request $request, SocialAuthenticationService $social, string $provider): JsonResponse|RedirectResponse
    {
        try {
            $socialiteUser = Socialite::driver($provider)->user();
        } catch (Throwable) {
            return $this->failed($request, 'That sign-in attempt could not be completed. Please try again.');
        }

        if (! $socialiteUser->getEmail()) {
            return $this->failed($request, "Your {$provider} account doesn't have a verified email address to sign in with.");
        }

        try {
            $user = $social->findOrCreateUser($provider, $socialiteUser);
        } catch (ValidationException $e) {
            return $this->failed($request, $e->validator->errors()->first());
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        if ($request->wantsJson()) {
            return response()->json(['data' => new UserResource($user)]);
        }

        return redirect()->intended(config('fortify.home'));
    }

    private function failed(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
