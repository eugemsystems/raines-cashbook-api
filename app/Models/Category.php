<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $name
 * @property string $kind
 * @property string|null $code
 * @property int|null $parent_id
 * @property string|null $class
 * @property int|null $default_tax_code_id
 * @property string|null $export_code
 * @property bool $is_seeded
 * @property int $sort
 * @property CarbonInterface|null $archived_at
 */
class Category extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_seeded' => 'boolean', 'archived_at' => 'datetime'];
    }
}
