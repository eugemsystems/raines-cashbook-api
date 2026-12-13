<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Models\BusinessMember;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UpdateLastBusinessController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $request->validate(['business_id' => ['required', 'string']]);

        $member = BusinessMember::query()
            ->where('user_id', $request->user()->id)
            ->where('status', MemberStatus::Active->value)
            ->whereHas('business', fn ($q) => $q->where('ulid', $request->string('business_id')->toString()))
            ->first();

        abort_if($member === null, 404);

        $request->user()->forceFill(['last_business_id' => $member->business_id])->save();

        return response()->noContent();
    }
}
