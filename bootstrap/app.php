<?php

use App\Http\Middleware\ApplySecurityHeaders;
use App\Http\Middleware\EnsureBusinessCan;
use App\Http\Middleware\EnsureBusinessMember;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureIpIsAllowlisted;
use App\Http\Middleware\EnsureMfaCompliance;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePasswordIsConfirmed;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventMutationsWhileImpersonatingReadOnly;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Traefik/nginx in Docker the proxy sets X-Forwarded-*; trust it so URLs and cookies are https.
        env('TRUST_PROXIES') && $middleware->trustProxies(at: env('TRUST_PROXIES') === '*' ? '*' : explode(',', (string) env('TRUST_PROXIES')));

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(ApplySecurityHeaders::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // At most 12 preload links: each carries the CSP nonce, and the full list made the headers bigger than
            // nginx's default 4 KB buffer (a 502). The page's own <link rel="modulepreload"> tags still preload the rest.
            AddLinkHeadersForPreloadedAssets::using(12),
        ]);

        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        // A general ceiling for every /api/v1 route (FortifyServiceProvider's
        // `api` limiter) — Laravel 11's slim skeleton doesn't add one to the
        // `api` group by default, unlike the old Kernel-based `throttle:api`
        // convention, so without this every route lacking its own narrower
        // named throttle (login, register, two-factor, ...) had none at all.
        $middleware->api(append: [
            'throttle:api',
            PreventMutationsWhileImpersonatingReadOnly::class,
            // Opt-in and off by default (Section 6.2) — a no-op unless an
            // admin has explicitly turned on the MFA enforcement setting.
            EnsureMfaCompliance::class,
        ]);

        $middleware->alias([
            'api.password.confirm' => EnsurePasswordIsConfirmed::class,
            'ip.allowlist' => EnsureIpIsAllowlisted::class,
            'module' => EnsureModuleEnabled::class,
            'idempotent' => EnsureIdempotency::class,
            'business.member' => EnsureBusinessMember::class,
            'business.can' => EnsureBusinessCan::class,
        ]);

        // So the Maintenance module's own admin page and toggle API stay
        // reachable to flip the site back up — without this, going down
        // would 503 the very controls needed to come back up again.
        $middleware->preventRequestsDuringMaintenance([
            'admin/maintenance',
            'settings/maintenance',
            'api/v1/maintenance',
            'api/v1/maintenance/*',
            // Payment providers keep calling while the site is down; dropping a callback would leave a paid invoice unrecorded.
            'api/v1/billing/webhooks/*',
            // Inbound email/WhatsApp deliveries are retried by the sender, but better received than dropped.
            'api/v1/webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
