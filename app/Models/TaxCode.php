<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $name
 * @property string $code
 * @property int $rate_bps
 * @property string $kind
 * @property bool $inclusive_default
 * @property bool $is_active
 */
class TaxCode extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inclusive_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
