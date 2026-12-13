<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A bank statement for one money account.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $money_account_id
 * @property CarbonInterface $period_start
 * @property CarbonInterface $period_end
 * @property int $opening_balance_minor
 * @property int $closing_balance_minor
 * @property string $source
 * @property string $status
 */
class BankStatement extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date'];
    }
}
