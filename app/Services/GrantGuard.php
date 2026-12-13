<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Stops anyone raising access beyond their own: an actor may only hand out
 * roles and permissions made of permissions they hold natively (through their
 * own roles or direct permissions). Permissions merely lent by a temporary
 * elevation do not count, so an elevated user cannot turn a temporary grant
 * into a permanent one. Super-admin is unrestricted.
 */
class GrantGuard
{
    /**
     * @param  array<int|string, mixed>  $permissions
     */
    public function assertMayGrantPermissions(User $actor, array $permissions, string $field): void
    {
        if ($actor->hasRole('super-admin')) {
            return;
        }

        $held = $actor->getAllPermissions()->pluck('name')->all();
        $missing = array_values(array_diff($permissions, $held));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                $field => ['You cannot grant permissions you do not hold yourself: '.implode(', ', $missing).'.'],
            ]);
        }
    }

    /**
     * @param  array<int|string, mixed>  $roleNames
     */
    public function assertMayGrantRoles(User $actor, array $roleNames, string $field = 'roles'): void
    {
        if ($actor->hasRole('super-admin') || $roleNames === []) {
            return;
        }

        $permissions = [];

        foreach (Role::query()->whereIn('name', $roleNames)->where('guard_name', 'web')->with('permissions')->get() as $role) {
            foreach ($role->permissions as $permission) {
                $permissions[] = $permission->name;
            }
        }

        $this->assertMayGrantPermissions($actor, array_values(array_unique($permissions)), $field);
    }
}
