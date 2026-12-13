<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\PasswordConfirmedRequest;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Business;
use App\Services\Businesses\BusinessAccess;
use App\Services\Businesses\BusinessOwnershipService;

class TransferBusinessOwnershipController extends Controller
{
    public function __invoke(PasswordConfirmedRequest $request, Business $business, BusinessOwnershipService $ownership, BusinessAccess $access): BusinessResource
    {
        $request->validate(['user_id' => ['required', 'string']]);

        $business = $ownership->transfer($business, $request->user(), $request->string('user_id')->toString());

        // The membership held by the request is stale now; describe the caller's new (Admin) role.
        $request->attributes->remove('business_member');
        $business->setAttribute('my_role_enum', $access->roleFor($request->user(), $business));

        return new BusinessResource($business);
    }
}
