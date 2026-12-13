<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessInvitationResource;
use App\Models\Business;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListInvitationsController extends Controller
{
    public function __invoke(Business $business): AnonymousResourceCollection
    {
        return BusinessInvitationResource::collection($business->invitations()->latest('id')->limit(200)->get());
    }
}
