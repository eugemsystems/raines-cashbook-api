<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\AuditLogService;
use App\Services\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StopImpersonationController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * "Return to admin" (Section 6.5) — must work from any page, so this
     * only needs an authenticated session, not the manage-users ability
     * (the target being impersonated is who's "authenticated" right now).
     */
    public function __invoke(Request $request, ImpersonationService $impersonation, AuditLogService $auditLog): JsonResponse
    {
        $target = $request->user();
        $admin = $impersonation->stop($request);

        if ($admin) {
            $auditLog->record('admin.impersonation.stopped', $admin, $target, ipAddress: $request->ip());
        }

        return response()->json(['data' => $admin ? new UserResource($admin) : null]);
    }
}
