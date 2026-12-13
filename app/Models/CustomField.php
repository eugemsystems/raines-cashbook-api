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
 * @property int|null $book_id
 * @property string $label
 * @property string $type
 * @property list<string>|null $options
 * @property bool $required
 * @property int $sort
 * @property CarbonInterface|null $archived_at
 */
class CustomField extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'archived_at' => 'datetime'];
    }
}
