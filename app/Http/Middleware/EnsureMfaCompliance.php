<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Build plan Section 6.2's MFA enforcement policy — opt-in and off by
 * default (SettingsService::isTwoFactorRequiredFor()), so it can never
 * affect an installation that hasn't explicitly turned it on. Once
 * enabled (globally or for specific roles, via the System settings
 * screen), a user who hasn't set up TOTP or a passkey is blocked from
 * everything except the handful of routes needed to actually satisfy the
 * requirement, sign out, or read their own status.
 */
class EnsureMfaCompliance
{
    /**
     * Route names a non-compliant user must still be able to reach —
     * otherwise there'd be no way for them to ever become compliant, or
     * even to sign out.
     *
     * @var list<string>
     */
    private const EXEMPT_ROUTES = [
        'v1.user',
        'v1.auth.logout',
        'v1.auth.confirm-password',
        'v1.auth.confirmed-password-status',
    ];

    /**
     * @var list<string>
     */
    private const EXEMPT_ROUTE_PATTERNS = [
        'v1.auth.two-factor.*',
        'v1.auth.passkeys.*',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $this->settings->isTwoFactorRequiredFor($user)) {
            return $next($request);
        }

        if ($user->hasEnabledTwoFactorAuthentication() || $user->passkeys()->exists()) {
            return $next($request);
        }

        if ($request->routeIs([...self::EXEMPT_ROUTES, ...self::EXEMPT_ROUTE_PATTERNS])) {
            return $next($request);
        }

        abort(403, 'Two-factor authentication (or a passkey) is required for your account before you can continue.');
    }
}
