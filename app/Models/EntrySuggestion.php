<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the assistant (rules, history or the model) proposed. Never written to the ledger by itself.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $kind category|receipt|match
 * @property int|null $statement_line_id
 * @property string $input_hash
 * @property string|null $input
 * @property array<string, mixed> $suggestion
 * @property string $confidence
 * @property string $source rules|history|ai
 * @property string $status pending|accepted|rejected|edited
 * @property int|null $decided_by
 * @property CarbonInterface|null $decided_at
 */
class EntrySuggestion extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['suggestion' => 'array', 'decided_at' => 'datetime'];
    }
}
