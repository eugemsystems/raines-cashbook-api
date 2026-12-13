<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Services\Businesses\BusinessInvitationService;
use Illuminate\Http\Request;

class AcceptInvitationController extends Controller
{
    public function __invoke(Request $request, BusinessInvitationService $invitations): BusinessResource
    {
        $request->validate(['token' => ['required', 'string', 'max:200']]);

        $member = $invitations->accept($request->user(), $request->string('token')->toString());
        $business = $member->business;
        $business->setAttribute('my_role_enum', $member->role);

        return new BusinessResource($business->load('category', 'type'));
    }
}
