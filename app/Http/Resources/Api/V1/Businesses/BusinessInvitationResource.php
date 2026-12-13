<?php

namespace App\Http\Resources\Api\V1\Businesses;

use App\Models\BusinessInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BusinessInvitation
 */
class BusinessInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'book_ids' => $this->book_ids,
            'status' => $this->status(),
            'expires_at' => $this->expires_at,
            'accepted_at' => $this->accepted_at,
            'revoked_at' => $this->revoked_at,
            'created_at' => $this->created_at,
        ];
    }
}
