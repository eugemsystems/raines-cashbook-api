<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\UserStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether todo assignment is open to everyone or confined to specific
 * roles — the single `todos.assignable_roles` setting (a comma-separated
 * list, same convention as `security.require_2fa_for_roles`) governs both
 * who may assign a todo to someone else and who may be assigned one.
 */
class TodoAssignmentPolicy
{
    /**
     * @return list<string>
     */
    public function restrictedToRoles(): array
    {
        $raw = (string) Setting::get('todos.assignable_roles', '');

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public function userMayAssignToOthers(User $user): bool
    {
        $roles = $this->restrictedToRoles();

        return $roles === [] || $user->hasAnyRole($roles);
    }

    /**
     * Active users eligible to be assigned a todo by someone else — every
     * active user when unrestricted, otherwise only those holding one of
     * the configured roles.
     *
     * @return Builder<User>
     */
    public function assignableUsersQuery(): Builder
    {
        $query = User::query()->where('status', UserStatus::Active);

        $roles = $this->restrictedToRoles();

        if ($roles !== []) {
            $query->role($roles);
        }

        return $query;
    }
}
