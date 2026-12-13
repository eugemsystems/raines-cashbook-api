<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use App\Services\PermissionRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return list<string>
     */
    private function effectivePermissions(): array
    {
        $held = [];

        foreach (app(PermissionRegistry::class)->enabledNames() as $permission) {
            if ($this->can($permission)) {
                $held[] = $permission;
            }
        }

        return $held;
    }

    /**
     * True if the user holds at least one settings-page permission — what
     * decides whether the "System" entry shows in the sidebar at all.
     */
    private function canManageAnySetting(): bool
    {
        foreach (array_keys((array) config('permissions.groups.Settings')) as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ulid' => $this->ulid,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'bio' => $this->bio,
            'avatar_url' => $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null,
            'status' => $this->status,
            'email_verified_at' => $this->email_verified_at,
            'two_factor_enabled' => (bool) $this->two_factor_confirmed_at,
            'is_super_admin' => $this->hasRole('super-admin'),
            // Every core.* permission the user effectively holds (super-admin and
            // active elevations resolve to all of them via Gate::before) — the
            // frontend gates individual actions on these, in lockstep with the
            // route gates. The can_* flags below are conveniences over it.
            'permissions' => $this->effectivePermissions(),
            'can_manage_settings' => $this->canManageAnySetting(),
            'can_view_users' => $this->can('core.users.view'),
            'can_moderate_users' => $this->can('core.users.moderate'),
            'can_manage_roles' => $this->can('core.roles.manage'),
            'can_view_dashboard_overview' => $this->can('core.dashboard.view_overview'),
        ];
    }
}
