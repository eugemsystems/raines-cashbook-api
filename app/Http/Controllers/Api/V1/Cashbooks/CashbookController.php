<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Services\Businesses\BusinessAccess;
use Illuminate\Http\Request;

/**
 * Shared lookups for the cashbooks controllers. Every row is found through
 * `forBusiness()` — the business is the one `business.member` already verified —
 * so a ulid from another tenant is simply "not found" (404).
 */
abstract class CashbookController extends Controller
{
    /**
     * A book the caller may see; employees get 404 for books they are not assigned to.
     * Pass a capability (e.g. `books.manage`, `entries.create`) to also require it (403).
     */
    protected function book(Request $request, Business $business, string $ulid, ?string $capability = null): Book
    {
        $access = app(BusinessAccess::class);
        $book = Book::query()->forBusiness($business)->where('ulid', $ulid)->first();

        abort_if($book === null || ! $access->canAccessBook($request->user(), $business, $book), 404);

        if ($capability !== null) {
            abort_unless($access->can($request->user(), $business, $capability, $book), 403, 'You do not have permission to do that.');
        }

        return $book;
    }

    protected function ip(Request $request): ?string
    {
        return $request->ip();
    }
}
