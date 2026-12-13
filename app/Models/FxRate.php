<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A platform reference exchange rate for one day (provider feed or admin override).
 *
 * @property int $id
 * @property CarbonInterface $rate_date
 * @property string $base
 * @property string $quote
 * @property string $rate
 * @property string $source
 */
class FxRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_date' => 'date'];
    }
}
