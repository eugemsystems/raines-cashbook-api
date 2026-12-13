<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One receipt ZIMRA has been (or is about to be) told about: a fiscal invoice, or a credit note that cancels one.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $sales_document_id
 * @property string $type invoice|credit_note
 * @property int $fiscal_day_no
 * @property int $receipt_counter
 * @property int $receipt_global_no
 * @property string $receipt_date
 * @property string $currency
 * @property int $total_minor
 * @property array<string, mixed> $payload
 * @property string $hash
 * @property string $signature
 * @property string $verification_code
 * @property string $qr_data
 * @property string $status pending|submitted|rejected
 * @property int|null $fdms_receipt_id
 * @property list<array<string, string>>|null $validation_errors
 * @property string|null $last_error
 * @property int $attempts
 */
class ZimraReceipt extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'validation_errors' => 'array', 'submitted_at' => 'datetime', 'total_minor' => 'integer'];
    }

    /** @return BelongsTo<SalesDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id')->withTrashed();
    }
}
