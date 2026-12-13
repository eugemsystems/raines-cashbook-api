<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Business;
use App\Models\BusinessMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowMeContextController extends Controller
{
    /** One call for app bootstrap: user, memberships, onboarding state, last business. */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $memberships = $user->businessMemberships()->where('status', MemberStatus::Active->value)
            ->whereHas('business')->with('business.category', 'business.type')->get();

        $businesses = $memberships->map(function (BusinessMember $m): Business {
            $b = $m->business;
            $b->setAttribute('my_role_enum', $m->role);

            return $b;
        })->values();

        $last = $businesses->firstWhere('id', $user->last_business_id) ?? $businesses->first();

        return response()->json(['data' => [
            'user' => [
                'id' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'country' => $user->country,
                'locale' => $user->locale,
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            'can_create_business' => $user->can('businesses.setup.create'),
            'onboarding_completed_at' => $user->onboarding_completed_at,
            'last_business_id' => $last?->ulid,
            'businesses' => BusinessResource::collection($businesses)->resolve($request),
        ]]);
    }
}
