<?php

use App\Http\Controllers\Api\V1\Auth\MagicLinkLoginController;
use App\Http\Controllers\Api\V1\Auth\SocialCallbackController;
use App\Http\Controllers\Api\V1\Auth\SocialRedirectController;
use App\Http\Controllers\Api\V1\Auth\VerifyEmailController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;

/*
|--------------------------------------------------------------------------
| Auth page shells
|--------------------------------------------------------------------------
|
| Fortify's own routes are disabled (Fortify::ignoreRoutes(), see
| FortifyServiceProvider) — every auth *action* lives under /api/v1/auth/*
| (Section 2). These GET routes are what's left: rendering the Inertia page
| shell at each URL, exactly as Fortify's view routes used to. The route
| names match Fortify's own, so nothing generating a URL to them needed
| to change (login(), register(), password.reset notification link, etc.).
|
*/

Route::middleware('guest')->group(function (): void {
    Route::get('/login', fn () => Inertia::render('auth/login', [
        'canResetPassword' => Features::enabled(Features::resetPasswords()),
        'status' => session('status'),
    ]))->name('login');

    Route::get('/forgot-password', fn () => Inertia::render('auth/forgot-password', [
        'status' => session('status'),
    ]))->name('password.request');

    Route::get('/reset-password/{token}', fn (Request $request, string $token) => Inertia::render('auth/reset-password', [
        'email' => $request->query('email'),
        'token' => $token,
        'passwordRules' => Password::defaults()->toPasswordRulesString(),
    ]))->name('password.reset');

    Route::get('/two-factor-challenge', function (Request $request) {
        if (! $request->session()->has('login.id')) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    })->name('two-factor.login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', function (Request $request) {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->intended(config('fortify.home'))
            : Inertia::render('auth/verify-email');
    })->name('verification.notice');

    Route::get('/user/confirm-password', fn () => Inertia::render('auth/confirm-password'))
        ->name('password.confirm');
});

// Kept at its original /api/v1/... path (the emailed link and
// AppServiceProvider's createUrlUsing() override both point here) but
// registered under `web`, not `api`. No `auth` gate: the link is often opened
// on a phone that is not signed in, and the signature plus the address hash
// already prove who it was sent to.
Route::get('/api/v1/auth/email/verify/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->where('id', '[0-9]+')
    ->name('v1.auth.email.verify');

// Same reasoning: a magic link is clicked from an email, so it needs a
// session regardless of Referer. No `guest`/`auth` gate — it's a login
// mechanism in its own right, usable whether or not something else is
// already signed in on this browser.
Route::get('/api/v1/auth/magic-link/{id}/{token}', MagicLinkLoginController::class)
    ->middleware('throttle:magic-link')
    ->where('id', '[0-9]+')
    ->name('magic-link.login');

// Same reasoning again: the provider redirects the browser straight back
// here, and Socialite's own CSRF protection (the `state` param) is
// session-bound, so both legs need a session regardless of Referer.
Route::middleware('throttle:social')->where(['provider' => 'google|github'])->group(function (): void {
    Route::get('/api/v1/auth/{provider}/redirect', SocialRedirectController::class)
        ->name('social.redirect');

    Route::get('/api/v1/auth/{provider}/callback', SocialCallbackController::class)
        ->name('social.callback');
});
