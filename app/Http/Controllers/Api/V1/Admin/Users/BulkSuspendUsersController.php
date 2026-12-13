<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\BulkUserIdsRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\UserStatus;
use Illuminate\Http\JsonResponse;

class BulkSuspendUsersController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Runs the single-user suspend endpoint's own guardrail (can't suspend
     * yourself) once per selected user, rather than duplicating a separate
     * bulk-only rule set.
     */
    public function __invoke(BulkUserIdsRequest $request, AuditLogService $auditLog): JsonResponse
    {
        $admin = $request->user();

        $succeeded = [];
        $failed = [];

        foreach (User::whereIn('id', $request->input('user_ids'))->get() as $user) {
            if ($admin->is($user)) {
                $failed[] = ['id' => $user->id, 'reason' => 'You cannot suspend your own account.'];

                continue;
            }

            $user->forceFill(['status' => UserStatus::Suspended])->save();

            $auditLog->record('admin.user.suspended', $admin, $user, ipAddress: $request->ip());

            $succeeded[] = $user->id;
        }

        return response()->json(['data' => ['succeeded' => $succeeded, 'failed' => $failed]]);
    }
}
