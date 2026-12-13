<?php

namespace App\Http\Resources\Api\V1\Businesses;

use App\Models\Business;
use App\Models\BusinessMember;
use App\Services\Businesses\BusinessAccess;
use App\Services\Businesses\BusinessCurrencyService;
use App\Services\Businesses\ProfileStrength;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Business
 */
class BusinessResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $member = $request->attributes->get('business_member');
        $member = $member instanceof BusinessMember && $member->business_id === $this->id ? $member : null;
        // An explicitly set role (list/context/transfer) wins over the request's membership.
        $role = $this->resource->getAttribute('my_role_enum') ?? $member?->role;
        $profile = app(ProfileStrength::class)->for($this->resource);

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'business_category_id' => $this->category?->ulid,
            'business_type_id' => $this->type?->ulid,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'staff_size' => $this->staff_size,
            'phone' => $this->phone,
            'email' => $this->email,
            'tax_number' => $this->tax_number,
            'registration_number' => $this->registration_number,
            'currency' => $this->currency,
            'extra_currencies' => array_values((array) ($this->extra_currencies ?? [])),
            'currencies' => $this->resource->currencies(),
            // The main currency cannot change once the books have amounts (it would relabel them without converting).
            'currency_locked' => app(BusinessCurrencyService::class)->hasData($this->resource),
            'timezone' => $this->timezone,
            'settings' => $this->settings,
            'profile_strength' => $profile['strength'],
            'incomplete_fields' => $profile['incomplete_fields'],
            'my_role' => $role?->value,
            'my_capabilities' => $role !== null ? BusinessAccess::capabilitiesForMember($role) : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
