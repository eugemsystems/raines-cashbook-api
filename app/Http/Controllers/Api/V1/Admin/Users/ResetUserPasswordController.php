<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResetUserPasswordController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Sends a reset-password email — an admin can never set a user's
     * password directly (Section 6.11), so this reuses the exact same
     * AuthService method the "forgot password" flow uses.
     */
    public function __invoke(Request $request, User $user, AuthService $authService, AuditLogService $auditLog): JsonResponse
    {
        $authService->sendPasswordResetLink($user->email);

        $auditLog->record('admin.user.password_reset_triggered', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['message' => 'Password reset link sent.']);
    }
}
