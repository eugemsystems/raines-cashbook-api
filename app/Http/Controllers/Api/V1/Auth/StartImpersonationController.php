<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\StartImpersonationRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\ImpersonationMode;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class StartImpersonationController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * A super-admin may impersonate anyone, including another super-admin
     * (Section 6.5 — super-admin carries none of the restrictions a
     * delegated helpdesk role would). The only hard block is impersonating
     * yourself, enforced in the service.
     */
    public function __invoke(StartImpersonationRequest $request, User $user, ImpersonationService $impersonation, AuditLogService $auditLog): JsonResponse
    {
        $admin = $request->user();
        $mode = $request->enum('mode', ImpersonationMode::class) ?? ImpersonationMode::Full;

        if (! $admin) {
            throw ValidationException::withMessages(['user' => ['Not authenticated.']]);
        }

        $impersonation->start($request, $admin, $user, $mode, $request->string('reason')->toString());

        $auditLog->record('admin.impersonation.started', $admin, $user, [
            'mode' => $mode->value,
            'reason' => $request->string('reason')->toString(),
        ], $request->ip());

        return response()->json(['data' => new UserResource($user)]);
    }
}
