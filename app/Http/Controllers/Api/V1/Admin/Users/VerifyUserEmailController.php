<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerifyUserEmailController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Marks the address verified directly — no verification email goes
     * out, unlike the resend-verification flow. For an account an admin
     * already knows is legitimate (a known employee/customer), there's no
     * need to make them click a link.
     */
    public function __invoke(Request $request, User $user, AuditLogService $auditLog): JsonResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();

            $auditLog->record('admin.user.email_verified', $request->user(), $user, ipAddress: $request->ip());
        }

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
