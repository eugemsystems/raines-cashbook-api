<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A just-in-time grant of one role's permissions (build plan Section 6.3),
 * checked live by AppServiceProvider's Gate::before rather than by
 * assigning a real spatie role — expiry is enforced purely by comparing
 * `expires_at`/`ended_at` against the current time on every request, with
 * no scheduled job required for correctness (ExpireElevatedRoles only
 * exists to close out the row and record an audit entry).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $role_id
 * @property int $granted_by_id
 * @property string $reason
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $ended_by_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'role_id', 'granted_by_id', 'reason', 'expires_at', 'ended_at', 'ended_by_id'])]
class ElevatedRole extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id')->withTrashed();
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
