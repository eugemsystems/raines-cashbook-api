<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use App\Enums\EntryType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Credit given or taken ("charge") and money paid against it ("payment"), per contact.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $contact_id
 * @property string $side receivable|payable
 * @property string $kind charge|payment
 * @property int $amount_minor
 * @property string $currency
 * @property CarbonInterface $happened_on
 * @property CarbonInterface|null $due_on
 * @property string|null $note
 * @property int|null $entry_id
 * @property int|null $created_by
 * @property int|null $sales_document_id
 * @property int|null $receipt_seq
 * @property-read SalesDocument|null $salesDocument
 * @property-read Entry|null $entry
 * @property-read Contact|null $contact
 */
class CreditRecord extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'happened_on' => 'date', 'due_on' => 'date'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class)->withTrashed();
    }

    /** @return BelongsTo<SalesDocument, $this> */
    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class);
    }

    /** The way money moves when this side is paid: they pay us (in), or we pay them (out). */
    public static function cashDirection(string $side): EntryType
    {
        return EntryType::fromKey($side === 'receivable' ? 'in' : 'out');
    }

    /**
     * What this record counts for. A payment that is also a cash entry follows that entry: editing it changes the
     * amount here, and deleting it (or turning it the other way round) means the money did not move after all.
     */
    public function countedMinor(): int
    {
        if ($this->entry_id === null) {
            return $this->amount_minor;
        }

        $entry = $this->entry;

        if ($entry === null || $entry->trashed() || $entry->type !== self::cashDirection($this->side)) {
            return 0;
        }

        return $entry->amount_minor; // the entry is in a cashbook of this record's currency
    }
}
