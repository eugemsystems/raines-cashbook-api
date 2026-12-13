<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\MoneyAccount;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transfer */
class TransferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $account = fn (int $id) => MoneyAccount::query()->withoutGlobalScopes()->whereKey($id)->first(['ulid', 'name', 'currency']);
        $from = $account($this->from_account_id);
        $to = $account($this->to_account_id);

        return [
            'id' => $this->ulid,
            'from_account' => ['id' => $from?->ulid, 'name' => $from?->name, 'currency' => $from?->currency],
            'to_account' => ['id' => $to?->ulid, 'name' => $to?->name, 'currency' => $to?->currency],
            'amount_from_minor' => $this->amount_from_minor,
            'amount_to_minor' => $this->amount_to_minor,
            'fx_rate' => $this->fx_rate,
            'fee_minor' => $this->fee_minor,
            'occurred_at' => $this->occurred_at,
            'note' => $this->note,
            'created_at' => $this->created_at,
        ];
    }
}
