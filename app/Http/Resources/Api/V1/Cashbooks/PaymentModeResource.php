<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\PaymentMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentMode */
class PaymentModeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->ulid, 'name' => $this->name, 'is_seeded' => $this->is_seeded, 'sort' => $this->sort, 'archived_at' => $this->archived_at];
    }
}
