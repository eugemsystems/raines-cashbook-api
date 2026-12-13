<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A scheduled entry or transfer template; see RecurringService.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $book_id
 * @property string $name
 * @property string $kind
 * @property array<string, mixed> $template
 * @property string $frequency
 * @property int $interval
 * @property int|null $by_weekday
 * @property int|null $by_monthday
 * @property CarbonInterface $starts_on
 * @property CarbonInterface|null $ends_on
 * @property int|null $max_occurrences
 * @property int $occurrences_count
 * @property CarbonInterface|null $next_run_on
 * @property string $status
 * @property bool $auto_post
 * @property string $catch_up
 * @property CarbonInterface|null $last_run_at
 * @property int|null $created_by
 */
class RecurringRule extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['template' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'next_run_on' => 'date', 'auto_post' => 'boolean', 'last_run_at' => 'datetime'];
    }
}
