<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\BulkUserIdsRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserLifecycleService;
use Illuminate\Http\JsonResponse;

class BulkDestroyUsersController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Same guardrails as the single-user destroy endpoint (can't delete
     * yourself, can't delete the last super-admin), re-checked on every
     * iteration since an earlier deletion in the same request can change
     * whether the next one would leave zero super-admins.
     */
    public function __invoke(BulkUserIdsRequest $request, UserLifecycleService $lifecycle, AuditLogService $auditLog): JsonResponse
    {
        $admin = $request->user();

        $succeeded = [];
        $failed = [];

        foreach (User::whereIn('id', $request->input('user_ids'))->get() as $user) {
            if ($admin->is($user)) {
                $failed[] = ['id' => $user->id, 'reason' => 'Use your own account settings to delete your account.'];

                continue;
            }

            if ($user->hasRole('super-admin') && ! User::role('super-admin')->where('id', '!=', $user->id)->exists()) {
                $failed[] = ['id' => $user->id, 'reason' => 'At least one super-admin must remain — assign another user before deleting this one.'];

                continue;
            }

            $lifecycle->deactivate($user);

            $auditLog->record('admin.user.deleted', $admin, $user, ipAddress: $request->ip());

            $succeeded[] = $user->id;
        }

        return response()->json(['data' => ['succeeded' => $succeeded, 'failed' => $failed]]);
    }
}
