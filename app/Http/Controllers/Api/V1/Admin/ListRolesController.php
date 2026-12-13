<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\RoleResource;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ListRolesController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Deliberately not `Role::withCount('users')`: that relation
     * (Role::users(), a morphedByMany) resolves its related model via
     * spatie's Guard::getDefaultName(), which falls back to
     * config('auth.defaults.guard') for the blank model instance Eloquent
     * builds internally — and `auth:sanctum` rewrites that config value to
     * 'sanctum' for the duration of an authenticated request (Laravel's
     * Auth::shouldUse()). The 'sanctum' guard's `provider` is null, so the
     * relation crashes. Counting straight from the pivot table sidesteps
     * the whole guard-resolution path.
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $userCounts = DB::table('model_has_roles')
            ->select('role_id', DB::raw('count(*) as aggregate'))
            ->groupBy('role_id')
            ->pluck('aggregate', 'role_id');

        $roles = Role::query()
            ->when($request->string('trashed')->toString() === 'only', fn ($query) => $query->onlyTrashed())
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->each(fn (Role $role) => $role->setAttribute('users_count', $userCounts->get($role->id, 0)));

        return RoleResource::collection($roles);
    }
}
