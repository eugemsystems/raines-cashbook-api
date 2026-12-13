<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

class SocialRedirectController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Sends the browser to the provider's consent screen. This is a plain
     * top-level navigation away from the app (there's no XHR/JSON variant of
     * "redirect the whole page"), and Socialite stores a `state` value in
     * the session to verify on the way back — so, like the magic-link and
     * email-verification routes, this lives under `web` (routes/auth.php),
     * not the Referer-gated `api` group.
     */
    public function __invoke(string $provider): RedirectResponse
    {
        return Socialite::driver($provider)->redirect();
    }
}
