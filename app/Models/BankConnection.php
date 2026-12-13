<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A linked bank feed. Lines it fetches go into bank statements, never straight into entries.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $money_account_id
 * @property string $provider
 * @property string $consent_ref
 * @property string $status
 * @property CarbonInterface|null $last_synced_at
 * @property CarbonInterface|null $expires_at
 * @property string|null $last_error
 */
class BankConnection extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected $hidden = ['consent_ref'];

    protected function casts(): array
    {
        return ['consent_ref' => 'encrypted', 'last_synced_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
