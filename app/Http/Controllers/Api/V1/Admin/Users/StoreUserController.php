<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\StoreUserRequest;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Services\AuditLogService;
use App\Services\AuthService;
use App\Services\GrantGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class StoreUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * An admin-created account gets a random password nobody (including the
     * admin) ever sees — the invited user sets their own via the same
     * password-reset link a "forgot password" request would send, so
     * account creation reuses AuthService::register() exactly as
     * self-registration does (Section 2 — one implementation).
     */
    public function __invoke(StoreUserRequest $request, AuthService $authService, AuditLogService $auditLog, GrantGuard $grantGuard): JsonResponse
    {
        $grantGuard->assertMayGrantRoles($request->user(), $request->array('roles'));

        $password = Str::password(32);
        $roles = $request->array('roles');
        $verifyEmail = $request->boolean('verify_email');

        $user = $authService->register([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $password,
            'password_confirmation' => $password,
        ], verifyEmail: $verifyEmail);

        // The optional profile fields — register() only takes credentials.
        $user->forceFill(array_filter([
            'phone' => $request->input('phone'),
            'job_title' => $request->input('job_title'),
            'bio' => $request->input('bio'),
        ], fn (mixed $value): bool => filled($value)))->save();

        $user->syncRoles($roles);

        $authService->sendPasswordResetLink($user->email);

        $auditLog->record('admin.user.created', $request->user(), $user, [
            'roles' => $roles,
            'email_auto_verified' => $verifyEmail,
        ], $request->ip());

        return response()->json(['data' => new AdminUserResource($user)], 201);
    }
}
