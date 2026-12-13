<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TodoAssignmentPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ListAssignableUsersController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Deliberately separate from the admin users list (`core.users.view`):
     * assigning a todo to a teammate is an everyday action for any
     * signed-in user, not an admin one — just their name and avatar, never
     * anything the full admin listing exposes.
     *
     * Empty when this user isn't allowed to assign to anyone else at all
     * (see TodoAssignmentPolicy) — the "Myself" option still works, it
     * just isn't offered as one from this list.
     */
    public function __invoke(Request $request, TodoAssignmentPolicy $policy): JsonResponse
    {
        if (! $policy->userMayAssignToOthers($request->user())) {
            return response()->json(['data' => []]);
        }

        $users = $policy->assignableUsersQuery()
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_path'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_path ? Storage::disk('public')->url($user->avatar_path) : null,
            ]);

        return response()->json(['data' => $users]);
    }
}
