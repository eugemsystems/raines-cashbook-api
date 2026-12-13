<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\ElevatedRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ElevatedRole
 */
class ElevatedRoleResource extends JsonResource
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
            'user_id' => $this->user_id,
            'user_name' => $this->user->name,
            'user_email' => $this->user->email,
            'granted_by_id' => $this->granted_by_id,
            'granted_by_name' => $this->grantedBy->name,
            'role' => $this->role?->name,
            'reason' => $this->reason,
            'expires_at' => $this->expires_at,
            'ended_at' => $this->ended_at,
            'is_active' => $this->isActive(),
            'created_at' => $this->created_at,
        ];
    }
}
