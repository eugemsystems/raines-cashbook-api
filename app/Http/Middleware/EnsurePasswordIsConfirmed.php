<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session-based step-up check, same key/semantics as Laravel's own
 * RequirePassword middleware — but that middleware unconditionally calls
 * $request->session(), which crashes (rather than denying) a non-stateful
 * request under the api middleware group, where no session ever starts.
 * This treats "no session" as "not confirmed" instead.
 */
class EnsurePasswordIsConfirmed
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lastConfirmedAt = $request->hasSession()
            ? $request->session()->get('auth.password_confirmed_at', 0)
            : 0;

        $secondsSinceConfirmed = Date::now()->unix() - $lastConfirmedAt;

        if ($secondsSinceConfirmed > config('auth.password_timeout', 900)) {
            return response()->json([
                'message' => 'Password confirmation required.',
            ], 423);
        }

        return $next($request);
    }
}
