<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * An anomaly alert; the fingerprint keeps the same finding from alerting twice.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $type
 * @property string $severity
 * @property string $title
 * @property list<string>|null $entry_ids
 * @property array<string, mixed>|null $evidence
 * @property string $fingerprint
 * @property string $status
 * @property CarbonInterface|null $dismissed_at
 */
class InsightAlert extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_ids' => 'array', 'evidence' => 'array', 'dismissed_at' => 'datetime'];
    }
}
