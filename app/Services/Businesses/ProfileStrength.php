<?php

namespace App\Services\Businesses;

use App\Models\Business;

/** The "profile strength" meter: weighted completeness of the business profile. */
class ProfileStrength
{
    /**
     * @return array{strength: int, incomplete_fields: list<string>}
     */
    public function for(Business $business): array
    {
        /** @var array<string, int> $weights */
        $weights = config('business_permissions.profile_weights', []);
        $score = 0;
        $incomplete = [];

        foreach ($weights as $field => $weight) {
            if (filled($business->getAttribute($field))) {
                $score += $weight;
            } else {
                $incomplete[] = $field;
            }
        }

        return ['strength' => min(100, $score), 'incomplete_fields' => $incomplete];
    }

    /** Recompute and persist the cached value. */
    public function refresh(Business $business): int
    {
        $strength = $this->for($business)['strength'];

        if ($business->profile_completeness !== $strength) {
            $business->forceFill(['profile_completeness' => $strength])->saveQuietly();
        }

        return $strength;
    }
}
