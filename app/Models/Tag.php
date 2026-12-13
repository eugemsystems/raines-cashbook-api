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
 */
class Tag extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];
}
