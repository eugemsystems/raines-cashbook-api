<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A push-notification token registered by the Flutter mobile client. Purely
 * a registry — this app never sends a push itself, so there's no provider
 * (FCM/APNs) dependency here; whatever job later sends notifications reads
 * from this table to know which devices to target.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property string $platform
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'token', 'platform'])]
class DeviceToken extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
