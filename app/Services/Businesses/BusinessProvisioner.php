<?php

namespace App\Services\Businesses;

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\BusinessDefaults;
use App\Support\Money\Currency;
use Illuminate\Support\Facades\DB;

/**
 * Creates businesses with their Primary Admin membership. Safe to re-run:
 * provisionFor() returns the user's existing workspace instead of making another.
 *
 * Phase 2 adds the first book + category/payment-mode seeding; Phase 3 the trial.
 */
class BusinessProvisioner
{
    public function __construct(
        private readonly ProfileStrength $strength,
        private readonly AuditLogService $audit,
    ) {}

    /** The default workspace made at sign-up (named after the user, as the reference does). */
    public function provisionFor(User $user): Business
    {
        $existing = Business::query()
            ->where('owner_id', $user->id)
            ->oldest('id')
            ->first();

        if ($existing !== null) {
            $this->rememberLastBusiness($user, $existing);

            return $existing;
        }

        $business = $this->create($user, ['name' => $user->name]);
        $this->audit->record('client.provisioned', $user, $business);

        return $business;
    }

    /**
     * @param  array<string, mixed>  $attributes  name (required) plus any profile field
     */
    public function create(User $owner, array $attributes): Business
    {
        return DB::transaction(function () use ($owner, $attributes): Business {
            $business = new Business;
            $business->fill($attributes);
            $business->owner_id = $owner->id;
            $business->currency = $this->currencyFor($attributes);
            $business->timezone = (string) ($attributes['timezone'] ?? config('platform.default_timezone', 'UTC'));
            $business->country ??= $owner->country;
            $business->save();

            BusinessMember::create([
                'business_id' => $business->id,
                'user_id' => $owner->id,
                'role' => BusinessRole::from(BusinessRole::PRIMARY_ADMIN),
                'status' => MemberStatus::Active,
                'joined_at' => now(),
            ]);

            // First book, default money account, categories and payment modes from the templates.
            app(BusinessDefaults::class)->seed($business, $owner);

            $this->strength->refresh($business);
            $this->rememberLastBusiness($owner, $business);

            return $business;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function currencyFor(array $attributes): string
    {
        $currency = isset($attributes['currency']) ? strtoupper((string) $attributes['currency']) : null;

        return $currency !== null && Currency::isSupported($currency)
            ? $currency
            : Currency::default()->code;
    }

    private function rememberLastBusiness(User $user, Business $business): void
    {
        if ($user->last_business_id === null) {
            $user->forceFill(['last_business_id' => $business->id])->saveQuietly();
        }
    }
}
