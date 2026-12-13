<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cash handed out against a one-time code.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $book_id
 * @property int $requested_by
 * @property string $collector_name
 * @property string $amount
 * @property string $currency
 * @property string $otp_hash
 * @property int $otp_attempts
 * @property string $status pending|issued|cancelled|expired|locked
 */
class CashCollection extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected $hidden = ['otp_hash'];

    protected function casts(): array
    {
        return ['otp_expires_at' => 'datetime', 'issued_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending' && ! $this->otp_expires_at->isPast();
    }
}
