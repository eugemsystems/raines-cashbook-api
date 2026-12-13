<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Users\GrantElevationRequest;
use App\Http\Resources\Api\V1\Admin\ElevatedRoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\ElevationService;
use Illuminate\Http\JsonResponse;

class GrantElevationController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Just-in-time elevation (build plan Section 6.3) — grants $user
     * the permissions of the chosen role for a bounded window, without a
     * permanent role assignment. See ElevationService and
     * AppServiceProvider's Gate::before for how it's enforced.
     */
    public function __invoke(GrantElevationRequest $request, User $user, ElevationService $elevation): JsonResponse
    {
        $grant = $elevation->grant(
            $request->user(),
            $user,
            Role::query()->where('name', $request->string('role')->toString())->where('guard_name', 'web')->firstOrFail(),
            $request->string('reason')->toString(),
            $request->integer('minutes'),
        );

        return response()->json(['data' => new ElevatedRoleResource($grant)], 201);
    }
}
