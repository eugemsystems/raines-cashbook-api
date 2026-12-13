<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class ShowUserController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Bound `withTrashed()` in the route so a deleted user can still be
     * opened — that's where its Restore action lives.
     */
    public function __invoke(User $user): JsonResponse
    {
        return response()->json(['data' => new AdminUserResource($user)]);
    }
}
