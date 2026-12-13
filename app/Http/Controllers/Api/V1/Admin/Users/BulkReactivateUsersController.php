<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\BulkUserIdsRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;

class BulkReactivateUsersController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(BulkUserIdsRequest $request, AuditLogService $auditLog): JsonResponse
    {
        $admin = $request->user();

        $succeeded = [];

        foreach (User::whereIn('id', $request->input('user_ids'))->get() as $user) {
            $user->forceFill(['status' => UserStatus::Active])->save();

            $auditLog->record('admin.user.reactivated', $admin, $user, ipAddress: $request->ip());

            $succeeded[] = $user->id;
        }

        return response()->json(['data' => ['succeeded' => $succeeded, 'failed' => []]]);
    }
}
