<?php

namespace App\Models;

use App\Casts\TeamRoleCast;
use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property BusinessRole $role
 * @property MemberStatus $status
 * @property int|null $invited_by
 * @property Carbon|null $joined_at
 * @property Carbon|null $removed_at
 */
class BusinessMember extends Model
{
    protected $guarded = ['id'];

    /** Access is remembered (see BusinessAccess), so a change here must make it forget. */
    protected static function booted(): void
    {
        $forget = fn (self $member) => \App\Services\Businesses\BusinessAccess::forget((int) $member->business_id);

        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            'role' => TeamRoleCast::class,
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }
}
