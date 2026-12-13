<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $business_id
 * @property string $base
 * @property string $quote
 * @property string $rate
 * @property int|null $created_by
 */
class BusinessFxOverride extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    /** @return numeric-string|null the business's rate for from→to (direct, or the inverse of to→from) */
    public static function rateFor(Business $business, string $from, string $to): ?string
    {
        $direct = static::query()->forBusiness($business)->where('base', $from)->where('quote', $to)->value('rate');

        if (is_numeric($direct) && (float) $direct > 0) {
            return bcadd((string) $direct, '0', 10);
        }

        $inverse = static::query()->forBusiness($business)->where('base', $to)->where('quote', $from)->value('rate');

        return is_numeric($inverse) && (float) $inverse > 0 ? bcdiv('1', (string) $inverse, 10) : null;
    }
}
