<?php

namespace App\Http\Middleware;

use App\Services\ImpersonationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces read-only impersonation mode (build plan Section 6.5) globally,
 * without every controller needing to check it individually — a read-only
 * impersonation session may only make GET/HEAD requests, plus the one
 * exception every session needs regardless of mode: ending the
 * impersonation itself.
 */
class PreventMutationsWhileImpersonatingReadOnly
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly ImpersonationService $impersonation) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isStopRoute = $request->routeIs('v1.auth.impersonate.stop');

        if (
            ! $isStopRoute
            && ! in_array($request->method(), self::SAFE_METHODS, true)
            && $this->impersonation->mode($request)?->value === 'read_only'
        ) {
            return response()->json([
                'message' => 'This action is unavailable while impersonating in read-only mode.',
            ], 403);
        }

        return $next($request);
    }
}
