<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something the business sells and keeps in stock.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $name
 * @property string|null $sku
 * @property string $unit
 * @property int $price_minor
 * @property int $avg_cost_minor
 * @property int|null $low_at_milli
 * @property CarbonInterface|null $archived_at
 */
class Product extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_minor' => 'integer', 'avg_cost_minor' => 'integer', 'low_at_milli' => 'integer', 'archived_at' => 'datetime'];
    }

    /** @return HasMany<StockMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(StockMove::class);
    }
}
