<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Admin-editable reference data.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property int $sort
 * @property bool $is_active
 */
class BusinessCategory extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<BusinessSubcategory, $this> */
    public function subcategories(): HasMany
    {
        return $this->hasMany(BusinessSubcategory::class);
    }
}
