<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use App\Enums\EntryType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One cash-in or cash-out line. `amount_minor` is always positive (gross, in the
 * account currency); the direction is `type`.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $book_id
 * @property int $account_id
 * @property EntryType $type
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $fx_rate
 * @property int $base_amount_minor
 * @property CarbonInterface $entry_at
 * @property int|null $contact_id
 * @property int|null $category_id
 * @property int|null $payment_mode_id
 * @property int|null $tax_code_id
 * @property int|null $net_amount_minor
 * @property int|null $tax_amount_minor
 * @property string|null $remarks
 * @property array<string, mixed>|null $custom
 * @property string $source
 * @property int|null $import_batch_id
 * @property int|null $transfer_id
 * @property bool $is_transfer
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property CarbonInterface|null $deleted_at
 */
class Entry extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => EntryType::class,
            'entry_at' => 'datetime',
            'custom' => 'array',
            'is_transfer' => 'boolean',
        ];
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'account_id');
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<PaymentMode, $this> */
    public function paymentMode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class);
    }

    /** @return BelongsTo<TaxCode, $this> */
    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'entry_tag');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Bills and receipts.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function files(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
