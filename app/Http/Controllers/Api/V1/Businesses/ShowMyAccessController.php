<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Businesses\BusinessAccess;
use App\Services\Coach\CoachService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How the signed-in person is in this business, for the page frame: their role and whether Ask AI is on. */
class ShowMyAccessController extends Controller
{
    public function __invoke(Request $request, Business $business, BusinessAccess $access): JsonResponse
    {
        $role = $access->roleFor($request->user(), $business);

        return response()->json(['data' => [
            'business' => ['id' => $business->ulid, 'name' => $business->name],
            'role' => $role?->value, 'role_label' => $role?->label(),
            // What this person may do here; the screens hide anything that is not on the list.
            'capabilities' => $role === null ? [] : BusinessAccess::capabilitiesFor($role),
            // Ask AI shows only when the server has a key and the business has not switched it off.
            'ai' => CoachService::availability($business),
        ]]);
    }
}
