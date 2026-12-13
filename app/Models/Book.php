<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $name
 * @property string|null $currency ISO 4217; every entry in the cashbook is in it (null on rows from before it existed = the business's)
 * @property string|null $description
 * @property CarbonInterface|null $archived_at
 * @property CarbonInterface|null $locked_until
 * @property int|null $created_by
 * @property array<string, mixed>|null $settings
 * @property int $cached_in_minor
 * @property int $cached_out_minor
 * @property int $cached_entries_count
 * @property CarbonInterface|null $last_entry_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class Book extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'locked_until' => 'date', 'last_entry_at' => 'datetime', 'settings' => 'array'];
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** The cashbook's currency; a cashbook from before currencies per cashbook uses its business's. */
    public function currencyCode(?Business $business = null): string
    {
        return $this->currency ?? ($business ?? Business::query()->findOrFail($this->business_id))->currency;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
