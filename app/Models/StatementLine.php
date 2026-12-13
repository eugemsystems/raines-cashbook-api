<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a bank statement; amount is signed (credit +, debit -).
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $statement_id
 * @property int $money_account_id
 * @property CarbonInterface $posted_on
 * @property string $description
 * @property string|null $reference
 * @property int $amount_minor
 * @property string $match_status
 */
class StatementLine extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['posted_on' => 'date'];
    }
}
