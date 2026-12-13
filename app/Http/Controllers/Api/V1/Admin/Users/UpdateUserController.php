<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\UpdateUserRequest;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;

class UpdateUserController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateUserRequest $request, User $user, AuditLogService $auditLog): JsonResponse
    {
        $user->update($request->safe()->only(['name', 'email', 'phone', 'job_title', 'bio']));

        if ($user->wasChanged()) {
            $auditLog->record('admin.user.updated', $request->user(), $user, ['changed' => $user->getChanges()], $request->ip());
        }

        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
