<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Contact */
class ContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->ulid, 'name' => $this->name, 'phone' => $this->phone_e164, 'type' => $this->type, 'notes' => $this->notes, 'created_at' => $this->created_at];
    }
}
