<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The tenant. Every ledger table carries `business_id`.
 *
 * @property int $id
 * @property string $ulid
 * @property int $owner_id
 * @property string $name
 * @property int|null $business_category_id
 * @property int|null $business_subcategory_id
 * @property int|null $business_type_id
 * @property string|null $address
 * @property string|null $city
 * @property string|null $country
 * @property string|null $staff_size
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $tax_number
 * @property string|null $registration_number
 * @property string $currency
 * @property string $timezone
 * @property int $profile_completeness
 * @property array<string, mixed>|null $settings
 * @property int|null $daily_summary_hour
 * @property bool|null $daily_summary_skip_quiet
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'name', 'business_category_id', 'business_subcategory_id', 'business_type_id', 'address', 'city',
    'country', 'staff_size', 'phone', 'email', 'tax_number', 'registration_number', 'currency',
    'timezone', 'settings', 'extra_currencies',
])]
class Business extends Model
{
    use HasPublicUlid, SoftDeletes;

    protected function casts(): array
    {
        return ['settings' => 'array', 'extra_currencies' => 'array'];
    }

    /**
     * Every currency this business keeps books in: the main one first, then the extra ones it ticked.
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        return array_values(array_unique([$this->currency, ...array_map('strtoupper', (array) ($this->extra_currencies ?? []))]));
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<BusinessCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BusinessCategory::class, 'business_category_id');
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class, 'business_type_id');
    }

    /** @return HasMany<Book, $this> */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    /** @return HasMany<BusinessMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** @return HasMany<BusinessMember, $this> */
    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', MemberStatus::Active->value);
    }

    /** @return HasMany<BusinessInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(BusinessInvitation::class);
    }

    /** Count of non-removed members. */
    public function memberCount(): int
    {
        return $this->members()->where('status', '!=', MemberStatus::Removed->value)->count();
    }

    public function primaryAdminMembership(): ?BusinessMember
    {
        return $this->members()
            ->where('role', BusinessRole::PRIMARY_ADMIN)
            ->where('status', '!=', MemberStatus::Removed->value)
            ->first();
    }
}
