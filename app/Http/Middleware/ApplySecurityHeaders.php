<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers (build plan Section 6.9) on every response —
 * hand-rolled rather than a package, matching this kit's "custom over new
 * dependency" convention. The Content-Security-Policy is skipped whenever
 * `app.debug` is on — the same condition routes/docs.php uses to decide
 * whether the CDN-script-loading Swagger UI page exists at all, and Vite's
 * dev server separately needs inline/eval'd scripts and a websocket
 * connection for HMR that a production-strength policy would block.
 */
class ApplySecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A fresh nonce per page: the page's own inline script (dark mode, in app.blade.php) and Vite's tags carry it,
        // so they run while any other inline script stays blocked.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! config('app.debug')) {
            // With a reCAPTCHA key saved, the sign-in and sign-up pages load Google's checkbox: its script and its frame.
            $google = filled(config('services.recaptcha.site_key'));
            $recaptchaScripts = $google ? ' https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/' : '';

            $response->headers->set('Content-Security-Policy', implode('; ', array_filter([
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'{$recaptchaScripts}",
                $google ? "frame-src 'self' https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/" : null,
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                // reCAPTCHA's script also calls back to Google from the page (api2/clr).
                "connect-src 'self'".($google ? ' https://www.google.com/recaptcha/' : ''),
                "frame-ancestors 'none'",
                "base-uri 'self'",
                "form-action 'self'",
            ])));
        }

        return $response;
    }
}
