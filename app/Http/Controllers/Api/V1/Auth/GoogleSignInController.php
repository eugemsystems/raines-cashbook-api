<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithSessionOrToken;
use App\Http\Controllers\Controller;
use App\Services\SocialAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

/**
 * "Continue with Google" for the customer site. The browser gets a signed Google ID token from Google's own button;
 * we check it with Google (right app, verified email, not expired), then sign in the person it belongs to, or
 * create their account and workspace the same way a password sign-up does.
 */
class GoogleSignInController extends Controller
{
    use RespondsWithSessionOrToken;

    /** Public: tells the sign-in page whether to show the Google button, and which app to ask Google for. */
    public function config(): JsonResponse
    {
        return response()->json(['data' => ['client_id' => (string) config('services.google.client_id')]]);
    }

    public function __invoke(Request $request, SocialAuthenticationService $social): JsonResponse
    {
        $data = $request->validate(['credential' => ['required', 'string', 'max:5000']]);
        $clientId = (string) config('services.google.client_id');

        if ($clientId === '') {
            throw ValidationException::withMessages(['credential' => 'Google sign-in is not set up yet.']);
        }

        try {
            $claims = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $data['credential']])->throw()->json();
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => 'Google could not confirm that sign-in. Please try again.']);
        }

        $valid = is_array($claims)
            && ($claims['aud'] ?? null) === $clientId
            && in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
            && filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ! empty($claims['email']) && ! empty($claims['sub'])
            && (int) ($claims['exp'] ?? 0) > time();

        if (! $valid) {
            throw ValidationException::withMessages(['credential' => 'Google could not confirm that sign-in. Please try again.']);
        }

        $google = (new SocialiteUser)->map(['id' => (string) $claims['sub'], 'name' => $claims['name'] ?? null, 'email' => (string) $claims['email'], 'nickname' => null]);
        $user = $social->findOrCreateUser('google', $google);

        if ($user->two_factor_confirmed_at !== null) {
            // The second step needs the password sign-in; do not let Google skip it.
            throw ValidationException::withMessages(['credential' => 'This account uses two-step verification. Please sign in with your email and password.']);
        }

        return $this->respondWithSessionOrToken($request, $user);
    }
}
