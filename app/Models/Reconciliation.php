<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A reconciliation of one account against one statement.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $money_account_id
 * @property int $statement_id
 * @property string $status
 * @property int|null $variance_minor
 * @property CarbonInterface|null $completed_at
 */
class Reconciliation extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
