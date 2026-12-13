<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\MemberStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessMemberResource;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListMembersController extends Controller
{
    public function __invoke(Business $business): AnonymousResourceCollection
    {
        $members = $business->members()->where('status', '!=', MemberStatus::Removed->value)
            ->with('user')->orderBy('id')->get();

        // Each member's cashbooks, for the Team screen (only Employees are limited by them).
        $books = Book::query()->forBusiness($business)->pluck('ulid', 'id');
        $access = BookMember::query()->whereIn('book_id', $books->keys())->whereIn('user_id', $members->pluck('user_id'))->orderBy('id')->get()->groupBy('user_id');
        $members->each(fn ($m) => $m->setAttribute('book_access', ($access[$m->user_id] ?? collect())
            ->map(fn (BookMember $b) => ['book_id' => (string) $books[$b->book_id], 'role' => $b->role, 'can_view_totals' => $b->can_view_totals])->values()->all()));

        return BusinessMemberResource::collection($members);
    }
}
