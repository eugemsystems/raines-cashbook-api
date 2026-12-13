<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\Book;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Totals are `null` when the viewer may not see totals (`show_totals` false on the resource instance).
 *
 * @mixin Book
 */
class BookResource extends JsonResource
{
    public bool $showTotals = true;

    public string $totalsCurrency = 'USD';

    /** `$currency` is the business's currency, used for a cashbook from before cashbooks had their own. */
    public function withTotals(bool $show, string $currency): static
    {
        $this->showTotals = $show;
        $this->totalsCurrency = $this->resource->currency ?? $currency;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'description' => $this->description,
            'currency' => $this->currency ?? $this->totalsCurrency,
            // A cashbook's currency is fixed once it has entries; start a new cashbook for another currency.
            'currency_locked' => $this->cached_entries_count > 0,
            'default_category_id' => ($this->settings ?? [])['default_category_id'] ?? null,
            'default_payment_mode_id' => ($this->settings ?? [])['default_payment_mode_id'] ?? null,
            'archived_at' => $this->archived_at,
            'locked_until' => $this->locked_until?->toDateString(),
            'totals' => $this->showTotals ? [
                'cash_in' => Money::of($this->cached_in_minor, $this->totalsCurrency)->toArray(),
                'cash_out' => Money::of($this->cached_out_minor, $this->totalsCurrency)->toArray(),
                'net' => Money::of($this->cached_in_minor - $this->cached_out_minor, $this->totalsCurrency)->toArray(),
            ] : null,
            'entries_count' => $this->cached_entries_count,
            'last_entry_at' => $this->last_entry_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
