<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Services\Businesses\BusinessInvitationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RevokeInvitationController extends Controller
{
    public function __invoke(Request $request, Business $business, string $invitation, BusinessInvitationService $invitations): Response
    {
        $model = BusinessInvitation::query()->where('business_id', $business->id)->where('ulid', $invitation)->firstOrFail();
        $invitations->revoke($model, $request->user());

        return response()->noContent();
    }
}
