<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The raw JSON health endpoint (routes/health.php) is meant for external
 * uptime monitors, which usually can't authenticate — but an admin can flip
 * `health.public_endpoint` off to require a signed-in session instead.
 */
class EnsureHealthEndpointAccessible
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $public = Setting::get('health.public_endpoint');
        $isPublic = $public === null ? true : $public === '1';

        abort_unless($isPublic || $request->user() !== null, 401);

        return $next($request);
    }
}
