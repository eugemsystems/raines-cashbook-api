<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    private const PROTECTED_ROLES = ['super-admin'];

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'permissions' => $this->permissions->pluck('name'),
            'users_count' => $this->users_count,
            // super-admin/level1 bypass every permission check (Gate::before)
            // regardless of what's assigned here, and Gate::before itself is
            // hardcoded to those two names — deleting either would silently
            // break that bypass for whoever holds it.
            'is_protected' => in_array($this->name, self::PROTECTED_ROLES, true),
            'deleted_at' => $this->deleted_at,
        ];
    }
}
