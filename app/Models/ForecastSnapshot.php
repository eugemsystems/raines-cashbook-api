<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored projection, kept so forecast accuracy can be trended.
 *
 * @property int $id
 * @property int $business_id
 * @property int $money_account_id
 * @property CarbonInterface $made_on
 * @property CarbonInterface $target_date
 * @property int $projected_minor
 * @property int $low_minor
 * @property int $high_minor
 * @property int|null $actual_minor
 */
class ForecastSnapshot extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['made_on' => 'date', 'target_date' => 'date'];
    }
}
