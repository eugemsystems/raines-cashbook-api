<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_category_id
 * @property string $name
 * @property bool $is_active
 */
class BusinessSubcategory extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
