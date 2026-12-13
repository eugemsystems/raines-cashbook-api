<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A container of money (cash box, bank account, mobile wallet) with its own currency.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $name
 * @property string $kind
 * @property string $currency
 * @property int $opening_balance_minor
 * @property CarbonInterface|null $opening_balance_date
 * @property string|null $institution
 * @property string|null $account_number_masked
 * @property bool $is_default
 * @property int $sort
 * @property int $cached_balance_minor
 * @property CarbonInterface|null $archived_at
 */
class MoneyAccount extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['opening_balance_date' => 'date', 'is_default' => 'boolean', 'archived_at' => 'datetime'];
    }
}
