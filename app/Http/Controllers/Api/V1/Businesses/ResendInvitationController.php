<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessInvitationResource;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Services\Businesses\BusinessInvitationService;
use Illuminate\Http\Request;

class ResendInvitationController extends Controller
{
    public function __invoke(Request $request, Business $business, string $invitation, BusinessInvitationService $invitations): BusinessInvitationResource
    {
        $model = BusinessInvitation::query()->where('business_id', $business->id)->where('ulid', $invitation)->firstOrFail();

        return new BusinessInvitationResource($invitations->resend($model, $request->user()));
    }
}
