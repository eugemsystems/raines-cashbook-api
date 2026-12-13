<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestoreUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The route binds the trashed user explicitly (`withTrashed()` — normal
     * route-model binding would 404 on a soft-deleted row). Restoring puts
     * the account back to Active and clears the deactivation clock, so the
     * purge job no longer counts it down.
     */
    public function __invoke(Request $request, User $user, AuditLogService $auditLog): JsonResponse
    {
        $user->restore();
        $user->forceFill(['status' => UserStatus::Active, 'deactivated_at' => null])->save();

        $auditLog->record('admin.user.restored', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
