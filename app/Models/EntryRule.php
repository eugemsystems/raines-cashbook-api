<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * "If an entry looks like this, fill in that" (plan §21.3). See RuleEngine.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int|null $book_id
 * @property string $name
 * @property int $priority
 * @property bool $enabled
 * @property bool $stop_on_match
 * @property list<array{field: string, op: string, value: mixed}> $conditions
 * @property list<array{type: string, value: mixed}> $actions
 * @property list<string> $apply_on
 * @property int $match_count
 * @property CarbonInterface|null $last_matched_at
 * @property int|null $created_by
 */
class EntryRule extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'stop_on_match' => 'boolean', 'conditions' => 'array', 'actions' => 'array', 'apply_on' => 'array', 'last_matched_at' => 'datetime'];
    }
}
