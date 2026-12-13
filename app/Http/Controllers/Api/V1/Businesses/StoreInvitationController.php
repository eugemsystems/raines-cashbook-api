<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\StoreInvitationRequest;
use App\Http\Resources\Api\V1\Businesses\BusinessInvitationResource;
use App\Models\Business;
use App\Services\Businesses\BusinessInvitationService;
use Illuminate\Http\JsonResponse;

class StoreInvitationController extends Controller
{
    /** Phase 3 adds the `entitled:members.max` check (402). */
    public function __invoke(StoreInvitationRequest $request, Business $business, BusinessInvitationService $invitations): JsonResponse
    {
        /** @var list<string>|null $bookIds */
        $bookIds = $request->input('book_ids');
        $phone = $request->input('phone');

        $invitation = $invitations->invite(
            $business,
            $request->user(),
            $request->string('email')->toString(),
            BusinessRole::from($request->string('role')->toString()),
            is_string($phone) ? $phone : null,
            $bookIds,
        );

        return (new BusinessInvitationResource($invitation))->response()->setStatusCode(201);
    }
}
