<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use App\Services\Businesses\MemberBookAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The cashbooks one member may use. Matters for Employees; other roles see every book. */
class MemberBooksController extends Controller
{
    public function __construct(private readonly MemberBookAccess $access) {}

    public function show(Business $business, string $member): JsonResponse
    {
        return response()->json(['data' => $this->access->for($business, $this->user($business, $member))]);
    }

    public function update(Request $request, Business $business, string $member): JsonResponse
    {
        $user = $this->user($business, $member);
        $data = $request->validate([
            'books' => ['present', 'array', 'max:200'],
            'books.*.book_id' => ['required', 'string', 'max:40', 'distinct'],
            'books.*.role' => ['sometimes', Rule::in(['data_operator', 'viewer'])],
            'books.*.can_view_totals' => ['sometimes', 'boolean'],
        ]);

        $this->access->set($business, $user, array_values($data['books']));

        return response()->json(['data' => $this->access->for($business, $user)]);
    }

    private function user(Business $business, string $ulid): User
    {
        $user = User::query()->where('ulid', $ulid)->first();
        $active = $user !== null && BusinessMember::query()->where('business_id', $business->id)->where('user_id', $user->id)
            ->where('status', '!=', MemberStatus::Removed->value)->exists();
        abort_unless($active, 404);

        return $user;
    }
}
