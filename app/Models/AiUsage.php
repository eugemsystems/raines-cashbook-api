<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One model call (or one answer served from the cache) for billing, quotas and the admin cost view.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $user_id
 * @property string $kind category|receipt|match
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property bool $cached
 * @property CarbonInterface $created_at
 */
class AiUsage extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $table = 'ai_usage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cached' => 'boolean'];
    }
}
