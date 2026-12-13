<?php

namespace App\Http\Resources\Api\V1\Businesses;

use App\Models\BusinessMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BusinessMember
 */
class BusinessMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->user->ulid,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'joined_at' => $this->joined_at,
            'books' => $this->when($this->resource->getAttribute('book_access') !== null, fn () => $this->resource->getAttribute('book_access')),
        ];
    }
}
