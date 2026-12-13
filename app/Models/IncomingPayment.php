<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment or refund reported by the Raines shop system, waiting for an accountant to check it and choose a cashbook.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $event
 * @property string $direction in|out
 * @property string|null $method
 * @property string|null $order_number
 * @property string $amount
 * @property string|null $order_total
 * @property string $currency
 * @property string $description
 * @property array<string, mixed>|null $details
 * @property string $status pending|flagged|approved|rejected
 * @property string|null $flag_reason
 */
class IncomingPayment extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'occurred_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'flagged'], true);
    }
}
