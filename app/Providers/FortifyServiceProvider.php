<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Fortify::ignoreRoutes() must run in register() — Fortify's own
     * service provider reads this flag in its boot(), and register() for
     * every provider runs before boot() for any of them (Section 2: every
     * auth action lives under /api/v1/auth/*, not Fortify's own routes;
     * see routes/auth.php for the page shells that took their place).
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        // General ceiling for every /api/v1 route (routes/api.php's whole
        // group — see bootstrap/app.php) that doesn't already have its own
        // narrower named limiter above. Keyed by user id when
        // authenticated (bearer token or session) so one heavy API
        // consumer can't exhaust another's quota, by IP otherwise.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->hasSession() ? $request->session()->get('login.id') : $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('magic-link', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;

            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $sessionId).'|'.$request->ip(),
            );
        });

        RateLimiter::for('social', function (Request $request) {
            return Limit::perMinute(15)->by($request->ip());
        });

        // --- Bookkeeping SaaS limiters (docs/SAAS-BACKEND-PLAN.md §6.7). Keyed by user so one
        // heavy client can't exhaust another's quota; per-business where the cost is per tenant. ---

        // Creating/editing entries, contacts and other ledger rows.
        // The public Contact us form: a few messages per email address, and a looser cap per address, which is shared
        // by everyone behind the customer site unless TRUST_PROXIES lets the visitor's own address through.
        RateLimiter::for('entries.write', function (Request $request) {
            return Limit::perMinute(120)->by('entries:'.($request->user()?->id ?: $request->ip()));
        });

        // Bulk import (CSV/Excel) — heavy, queued, and expensive to validate.
        RateLimiter::for('imports', function (Request $request) {
            return Limit::perHour(5)->by($this->tenantThrottleKey($request, 'imports'));
        });

        // Report/export generation (PDF/Excel).
        RateLimiter::for('exports', function (Request $request) {
            return Limit::perHour(20)->by($this->tenantThrottleKey($request, 'exports'));
        });

        // Ask Coach: a short burst limit; the monthly quota is enforced by the plan.
        RateLimiter::for('coach', function (Request $request) {
            return Limit::perMinute(20)->by('coach:'.($request->user()?->id ?: $request->ip()));
        });

        // Team invitations (each sends an email/SMS).
        RateLimiter::for('invitations', function (Request $request) {
            return Limit::perHour(30)->by($this->tenantThrottleKey($request, 'invitations'));
        });
    }

    /**
     * Per-business throttle key when the route names a business, else per user, else per IP, so one
     * tenant's heavy use can't throttle another's.
     */
    private function tenantThrottleKey(Request $request, string $prefix): string
    {
        $business = $request->route('business');
        $scope = match (true) {
            $business instanceof UrlRoutable => (string) $business->getRouteKey(),
            is_string($business) && $business !== '' => $business,
            default => (string) ($request->user()?->id ?: $request->ip()),
        };

        return $prefix.':'.$scope;
    }
}
