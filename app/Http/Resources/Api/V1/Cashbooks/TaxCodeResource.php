<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\TaxCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TaxCode */
class TaxCodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->ulid, 'name' => $this->name, 'code' => $this->code, 'rate_bps' => $this->rate_bps, 'kind' => $this->kind, 'inclusive_default' => $this->inclusive_default, 'is_active' => $this->is_active, 'zimra_tax_id' => $this->zimra_tax_id, 'effective_from' => $this->effective_from];
    }
}
