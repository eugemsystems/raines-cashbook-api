<?php

namespace App\Services\Businesses;

use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which cashbooks one person may use in one business. Only Employees are limited by it:
 * every other role sees every book.
 */
class MemberBookAccess
{
    /** @return list<array{book_id: string, role: string, can_view_totals: bool}> */
    public function for(Business $business, User $user): array
    {
        $books = Book::query()->forBusiness($business)->pluck('ulid', 'id');

        return BookMember::query()->where('user_id', $user->id)->whereIn('book_id', $books->keys())->orderBy('id')->get()
            ->map(fn (BookMember $m) => ['book_id' => (string) $books[$m->book_id], 'role' => $m->role, 'can_view_totals' => $m->can_view_totals])
            ->values()->all();
    }

    /**
     * Replaces the person's books in this business. Books are given by ulid and must be this business's.
     *
     * @param  list<array{book_id: string, role?: string, can_view_totals?: bool}>  $books
     */
    public function set(Business $business, User $user, array $books): void
    {
        $known = Book::query()->forBusiness($business)->whereIn('ulid', array_column($books, 'book_id'))->pluck('id', 'ulid');
        $rows = [];

        foreach ($books as $i => $book) {
            $id = $known[$book['book_id']] ?? null;

            if ($id === null) {
                throw ValidationException::withMessages(["books.{$i}.book_id" => 'That cashbook is not in this business.']);
            }

            $rows[$id] = ['role' => $book['role'] ?? 'data_operator', 'can_view_totals' => (bool) ($book['can_view_totals'] ?? false)];
        }

        DB::transaction(function () use ($business, $user, $rows): void {
            BookMember::query()->where('user_id', $user->id)
                ->whereIn('book_id', Book::query()->forBusiness($business)->select('id'))->delete();
            BusinessAccess::forget($business->id);

            foreach ($rows as $bookId => $row) {
                BookMember::create($row + ['book_id' => $bookId, 'user_id' => $user->id]);
            }
        });
    }

    /**
     * Gives the books chosen on an invitation, keeping any the person already has.
     *
     * @param  list<string>  $ulids
     */
    public function grant(Business $business, User $user, array $ulids): void
    {
        $ids = Book::query()->forBusiness($business)->whereIn('ulid', $ulids)->pluck('id');

        foreach ($ids as $id) {
            BookMember::query()->firstOrCreate(['book_id' => $id, 'user_id' => $user->id], ['role' => 'data_operator', 'can_view_totals' => false]);
        }
    }
}
