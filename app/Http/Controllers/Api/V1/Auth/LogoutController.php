<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * One endpoint for both auth modes (Section 2): a stateful request gets
     * its session torn down, a bearer-token request gets that token revoked.
     *
     * While impersonating, "log out" means "stop impersonating and return
     * to the admin account" (Section 6.5) — a full session teardown here
     * would strand the admin with no session at all, on whatever guest
     * page they happened to be on (e.g. the target's own /email/verify).
     */
    public function __invoke(Request $request, ImpersonationService $impersonation, AuditLogService $auditLog): JsonResponse
    {
        if ($request->attributes->get('sanctum') === true) {
            if ($impersonation->isImpersonating($request)) {
                $target = $request->user();
                $admin = $impersonation->stop($request);

                if ($admin) {
                    $auditLog->record('admin.impersonation.stopped', $admin, $target, ipAddress: $request->ip());
                }

                return response()->json(['message' => 'Stopped impersonating.']);
            }

            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $request->user()?->currentAccessToken()?->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }
}
