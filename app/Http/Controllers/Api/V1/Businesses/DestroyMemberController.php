<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Services\Businesses\BusinessMemberService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DestroyMemberController extends Controller
{
    public function __invoke(Request $request, Business $business, string $member, BusinessMemberService $members): Response
    {
        $actor = $request->attributes->get('business_member');
        abort_unless($actor instanceof BusinessMember, 404);
        $target = $members->findByUserUlid($business, $member) ?? abort(404);

        $members->remove($actor, $target);

        return response()->noContent();
    }
}
