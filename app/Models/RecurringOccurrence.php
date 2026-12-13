<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of a rule on one date (unique per rule and date).
 *
 * @property int $id
 * @property int $rule_id
 * @property int $business_id
 * @property CarbonInterface $occurrence_date
 * @property string $status
 * @property int|null $entry_id
 * @property int|null $transfer_id
 * @property string|null $error
 */
class RecurringOccurrence extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurrence_date' => 'date'];
    }
}
