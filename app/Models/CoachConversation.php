<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $user_id
 * @property int|null $book_id
 * @property string|null $title
 * @property Carbon $updated_at
 */
class CoachConversation extends Model
{
    use BelongsToBusiness;
    use HasPublicUlid;

    protected $guarded = ['id'];

    /** @return HasMany<CoachMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(CoachMessage::class, 'conversation_id');
    }
}
