<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * The admin-facing user shape (build plan Section 6.11) — unlike the
 * personal UserResource (which only ever describes the authenticated user
 * to themselves and so only exposes a boolean is_super_admin), this
 * exposes the full role list and lifecycle fields an admin needs to manage
 * someone else's account.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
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
            'roles' => $this->getRoleNames(),
            // Direct grants only — permissions inherited via a role aren't
            // repeated here, so the "Direct permissions" editor in the
            // admin UI doesn't show a role's permissions as if they were
            // this user's own to revoke.
            'permissions' => $this->getDirectPermissions()->pluck('name'),
            'created_at' => $this->created_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
