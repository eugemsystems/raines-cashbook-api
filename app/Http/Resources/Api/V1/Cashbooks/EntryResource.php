<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\Entry;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Entry */
class EntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'version' => $this->version,
            'type' => $this->type->key(),
            'amount' => Money::of($this->amount_minor, $this->currency)->toArray(),
            'base_amount_minor' => $this->base_amount_minor,
            'fx_rate' => $this->fx_rate,
            'net_amount_minor' => $this->net_amount_minor,
            'tax_amount_minor' => $this->tax_amount_minor,
            'entry_at' => $this->entry_at,
            'remarks' => $this->remarks,
            'custom' => $this->custom,
            'source' => $this->source,
            'is_transfer' => $this->is_transfer,
            'files_count' => $this->whenCounted('files'),
            'book_id' => $this->whenLoaded('book', fn () => $this->book->ulid),
            'account' => $this->whenLoaded('account', fn () => ['id' => $this->account->ulid, 'name' => $this->account->name, 'currency' => $this->account->currency]),
            'contact' => $this->whenLoaded('contact', fn () => $this->contact ? ['id' => $this->contact->ulid, 'name' => $this->contact->name] : null),
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->ulid, 'name' => $this->category->name] : null),
            'payment_mode' => $this->whenLoaded('paymentMode', fn () => $this->paymentMode ? ['id' => $this->paymentMode->ulid, 'name' => $this->paymentMode->name] : null),
            'tax_code' => $this->whenLoaded('taxCode', fn () => $this->taxCode ? ['id' => $this->taxCode->ulid, 'code' => $this->taxCode->code, 'rate_bps' => $this->taxCode->rate_bps] : null),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($t) => ['id' => $t->ulid, 'name' => $t->name])->all()),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->ulid, 'name' => $this->creator->name] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
