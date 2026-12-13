<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Business;
use App\Models\BusinessMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListBusinessesController extends Controller
{
    /** Every business the user is an active member of, with their role in each. */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $memberships = $request->user()->businessMemberships()
            ->where('status', MemberStatus::Active->value)
            ->whereHas('business')
            ->with('business.category', 'business.type')
            ->get();

        $businesses = $memberships->map(function (BusinessMember $membership): Business {
            $business = $membership->business;
            $business->setAttribute('my_role_enum', $membership->role);

            return $business;
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return BusinessResource::collection($businesses);
    }
}
