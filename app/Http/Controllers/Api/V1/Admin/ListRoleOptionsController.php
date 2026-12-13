<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListRoleOptionsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Just role names, for the pickers on the Users pages (assign roles,
     * filter by role, create a user). Deliberately separate from the full
     * roles list (which needs `core.roles.manage`): anyone who can assign,
     * create or browse users needs to know what roles exist, without being
     * able to see or edit their permissions.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->can('core.users.view') || $user->can('core.users.create') || $user->can('core.users.manage_roles'),
            403,
        );

        return response()->json(['data' => Role::query()->orderBy('name')->pluck('name')->all()]);
    }
}
