<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only, hash-chained per business. Never update or delete a row.
 *
 * @property int $id
 * @property int $business_id
 * @property int $entry_id
 * @property int $version
 * @property string $action
 * @property array<string, mixed> $changes
 * @property int|null $actor_id
 * @property string|null $ip
 * @property string|null $prev_hash
 * @property string $hash
 * @property CarbonInterface $created_at
 */
class EntryRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }
}
