<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReactivateUserController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, User $user, AuditLogService $auditLog): JsonResponse
    {
        $user->forceFill(['status' => UserStatus::Active])->save();

        $auditLog->record('admin.user.reactivated', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
