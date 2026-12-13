<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One end-of-day count of a cashbook's till.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $book_id
 * @property CarbonInterface $day
 * @property string $currency
 * @property int $opening_minor
 * @property int $cash_in_minor
 * @property int $cash_out_minor
 * @property int $counted_minor
 * @property int $collected_minor
 * @property string|null $collected_by
 * @property list<int> $payment_mode_ids
 * @property bool $include_unmarked
 * @property string|null $note
 * @property int|null $created_by
 * @property-read User|null $creator
 * @property-read Book|null $book
 */
class CashUp extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date', 'opening_minor' => 'integer', 'cash_in_minor' => 'integer', 'cash_out_minor' => 'integer', 'counted_minor' => 'integer', 'collected_minor' => 'integer', 'payment_mode_ids' => 'array', 'include_unmarked' => 'boolean'];
    }

    public function expectedMinor(): int
    {
        return $this->opening_minor + $this->cash_in_minor - $this->cash_out_minor;
    }

    /** Positive: more than expected. Negative: short. */
    public function differenceMinor(): int
    {
        return $this->counted_minor - $this->expectedMinor();
    }

    /** Left in the till for the next day. */
    public function closingMinor(): int
    {
        return $this->counted_minor - $this->collected_minor;
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
