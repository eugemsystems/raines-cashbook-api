<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * Allocation of (part of) a statement line to (part of) an entry.
 *
 * @property int $id
 * @property int $business_id
 * @property int $reconciliation_id
 * @property int $statement_line_id
 * @property int $entry_id
 * @property int $allocated_minor
 * @property string $method
 * @property float|null $confidence
 * @property string $status
 */
class ReconciliationMatch extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confidence' => 'float'];
    }
}
