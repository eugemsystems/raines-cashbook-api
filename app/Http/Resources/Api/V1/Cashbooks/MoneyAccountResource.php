<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\MoneyAccount;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MoneyAccount */
class MoneyAccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    /** False for members who may not see totals: they still pick an account when adding an entry, but not what it holds. */
    public bool $showBalance = true;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'kind' => $this->kind,
            'currency' => $this->currency,
            'opening_balance' => Money::of($this->opening_balance_minor, $this->currency)->toArray(),
            'opening_balance_date' => $this->opening_balance_date?->toDateString(),
            'institution' => $this->institution,
            'account_number_masked' => $this->account_number_masked,
            'is_default' => $this->is_default,
            'sort' => $this->sort,
            'balance' => $this->showBalance ? Money::of($this->cached_balance_minor, $this->currency)->toArray() : null,
            'archived_at' => $this->archived_at,
        ];
    }
}
