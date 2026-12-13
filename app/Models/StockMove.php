<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to the stock of a product.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $product_id
 * @property string $kind opening|purchase|sale|adjust
 * @property int $qty_milli
 * @property int|null $unit_price_minor
 * @property int|null $unit_cost_minor
 * @property CarbonInterface $happened_on
 * @property string|null $note
 * @property int|null $entry_id
 * @property int|null $contact_id
 * @property int|null $created_by
 * @property-read Entry|null $entry
 * @property-read Contact|null $contact
 * @property-read Product $product
 */
class StockMove extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['qty_milli' => 'integer', 'unit_price_minor' => 'integer', 'unit_cost_minor' => 'integer', 'happened_on' => 'date'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class)->withTrashed();
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
