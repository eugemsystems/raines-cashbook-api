<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One "apply to existing entries" run, with the previous values so it can be undone.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int|null $rule_id
 * @property int|null $user_id
 * @property string $status
 * @property int $changed_count
 * @property array<string, array<string, mixed>> $changes
 * @property CarbonInterface|null $undone_at
 * @property CarbonInterface $created_at
 */
class RuleRun extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'undone_at' => 'datetime'];
    }
}
