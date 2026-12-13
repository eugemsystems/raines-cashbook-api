<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\UpdateMemberRequest;
use App\Http\Resources\Api\V1\Businesses\BusinessMemberResource;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Services\Businesses\BusinessMemberService;

class UpdateMemberController extends Controller
{
    public function __invoke(UpdateMemberRequest $request, Business $business, string $member, BusinessMemberService $members): BusinessMemberResource
    {
        $actor = $request->attributes->get('business_member');
        abort_unless($actor instanceof BusinessMember, 404);
        $target = $members->findByUserUlid($business, $member) ?? abort(404);

        $updated = $members->update(
            $actor,
            $target,
            $request->filled('role') ? BusinessRole::from($request->string('role')->toString()) : null,
            $request->filled('status') ? MemberStatus::from($request->string('status')->toString()) : null,
        );

        return new BusinessMemberResource($updated->load('user'));
    }
}
