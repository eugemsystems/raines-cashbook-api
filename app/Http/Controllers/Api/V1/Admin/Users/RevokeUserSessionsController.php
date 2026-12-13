<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RevokeUserSessionsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Force-logout everywhere (Section 6.11) — every session and bearer
     * token for this user, no exceptions.
     */
    public function __invoke(Request $request, User $user, SessionService $sessions, AuditLogService $auditLog): JsonResponse
    {
        $sessions->revokeAll($user);

        $auditLog->record('admin.user.sessions_revoked', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['message' => 'All sessions revoked.']);
    }
}
