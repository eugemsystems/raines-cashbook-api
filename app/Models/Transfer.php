<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $book_id
 * @property int $from_account_id
 * @property int $to_account_id
 * @property int $amount_from_minor
 * @property int $amount_to_minor
 * @property string|null $fx_rate
 * @property int $fee_minor
 * @property int|null $fee_category_id
 * @property CarbonInterface $occurred_at
 * @property string|null $note
 * @property int|null $created_by
 */
class Transfer extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
