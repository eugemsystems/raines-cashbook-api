<?php

namespace App\Http\Middleware;

use App\Services\IpAllowlistService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts the admin panel to specific networks (build plan Section 6.7).
 * `super-admin`/`level1` always bypass this, regardless of the allowlist's
 * contents — the same break-glass reasoning as every other Gate::before
 * exemption in this app — so only a level2-5 session (e.g. the delegated
 * helpdesk role) can ever actually be blocked here, and an empty allowlist
 * blocks no one at all.
 */
class EnsureIpIsAllowlisted
{
    public function __construct(private readonly IpAllowlistService $allowlist) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // A permission, not a role name: any role can be trusted to work from
        // any network by granting it `core.ip_allowlist.bypass` (super-admin
        // holds every permission via Gate::before).
        if ($user && $user->can('core.ip_allowlist.bypass')) {
            return $next($request);
        }

        if (! $this->allowlist->isAllowed((string) $request->ip())) {
            abort(403, 'Your network is not permitted to access the admin panel.');
        }

        return $next($request);
    }
}
