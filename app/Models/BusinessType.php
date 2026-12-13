<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-editable reference data.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property int $sort
 * @property bool $is_active
 */
class BusinessType extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
