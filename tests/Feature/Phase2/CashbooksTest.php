<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\BusinessDefaults;
use App\Services\Cashbooks\LedgerAuditVerifier;
use App\Services\Cashbooks\TaxCalculator;
use App\Services\ModuleManager;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function cbOwner(): array
{
    test()->seed(BusinessTaxonomySeeder::class);
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $account = MoneyAccount::query()->forBusiness($business)->where('is_default', true)->firstOrFail();

    return [$user, $business, $book, $account];
}

function cbMember(Business $business, BusinessRole $role, ?Book $assign = null, string $bookRole = 'data_operator', bool $totals = false): User
{
    $user = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => $role, 'status' => MemberStatus::Active, 'joined_at' => now()]);

    if ($assign !== null) {
        BookMember::create(['book_id' => $assign->id, 'user_id' => $user->id, 'role' => $bookRole, 'can_view_totals' => $totals]);
    }

    return $user;
}

function cb(Business $b, string $path = ''): string
{
    return "/api/v1/businesses/{$b->ulid}{$path}";
}

function cbEntry(User $user, Business $b, Book $book, array $body = []): TestResponse
{
    Sanctum::actingAs($user);

    return test()->postJson(cb($b, "/books/{$book->ulid}/entries"), $body + ['type' => 'in', 'amount' => '100']);
}

// ---------------------------------------------------------------- provisioning

it('starts every business with a default account, a first book and template categories', function () {
    [, $business] = cbOwner();

    expect(Book::query()->forBusiness($business)->pluck('name')->all())->toBe(['Business Book'])
        ->and(MoneyAccount::query()->forBusiness($business)->where('is_default', true)->value('currency'))->toBe('USD')
        ->and(Category::query()->forBusiness($business)->where('name', 'Sales')->exists())->toBeTrue()
        ->and(DB::table('payment_modes')->where('business_id', $business->id)->where('name', 'EcoCash')->exists())->toBeTrue();
});

it('provisioning defaults are idempotent', function () {
    [$user, $business] = cbOwner();
    app(BusinessDefaults::class)->seed($business, $user);

    expect(Book::query()->forBusiness($business)->count())->toBe(1)
        ->and(MoneyAccount::query()->forBusiness($business)->count())->toBe(1)
        ->and(Category::query()->forBusiness($business)->where('name', 'Sales')->count())->toBe(1);
});

// ---------------------------------------------------------------- amounts and tax

it('evaluates an amount expression on the server', function () {
    [$user, $b, $book] = cbOwner();

    cbEntry($user, $b, $book, ['amount' => '100+200*3'])->assertCreated()
        ->assertJsonPath('data.amount.amount_minor', 70000)
        ->assertJsonPath('data.amount.formatted', '700.00')
        ->assertJsonPath('data.version', 1);
});

it('rejects bad amounts', function (string $amount) {
    [$user, $b, $book] = cbOwner();

    cbEntry($user, $b, $book, ['amount' => $amount])->assertUnprocessable()->assertJsonValidationErrors('amount');
})->with(['0', '-5', 'abc', '1/0', 'system("ls")', '1e5']);

it('splits tax with integer half-up rounding', function (int $typed, int $rate, bool $inclusive, array $expected) {
    expect(TaxCalculator::split($typed, $rate, $inclusive))->toBe($expected);
})->with([
    'exclusive 15%' => [10000, 1500, false, ['gross' => 11500, 'net' => 10000, 'tax' => 1500]],
    'inclusive 15%' => [11500, 1500, true, ['gross' => 11500, 'net' => 10000, 'tax' => 1500]],
    'exclusive rounds half up' => [333, 1500, false, ['gross' => 383, 'net' => 333, 'tax' => 50]],
    'inclusive rounds half up' => [100, 1500, true, ['gross' => 100, 'net' => 87, 'tax' => 13]],
    'zero rate' => [500, 0, false, ['gross' => 500, 'net' => 500, 'tax' => 0]],
]);

it('stores net, tax and gross when a tax code is used', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $tax = $this->postJson(cb($b, '/tax-codes'), ['name' => 'VAT', 'code' => 'VAT15', 'rate_bps' => 1500])->assertCreated()->json('data.id');

    cbEntry($user, $b, $book, ['amount' => '100', 'tax_code_id' => $tax])->assertCreated()
        ->assertJsonPath('data.amount.amount_minor', 11500)
        ->assertJsonPath('data.net_amount_minor', 10000)
        ->assertJsonPath('data.tax_amount_minor', 1500);

    cbEntry($user, $b, $book, ['amount' => '115', 'tax_code_id' => $tax, 'amount_includes_tax' => true])->assertCreated()
        ->assertJsonPath('data.net_amount_minor', 10000);
});

// ---------------------------------------------------------------- currency snapshot

it('keeps a cashbook in its own currency and only takes accounts in it', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $zar = $this->postJson(cb($b, '/accounts'), ['name' => 'ZAR wallet', 'currency' => 'ZAR'])->assertCreated()->json('data.id');

    // A USD cashbook refuses a rand account.
    cbEntry($user, $b, $book, ['account_id' => $zar, 'amount' => '1800'])->assertUnprocessable()->assertJsonValidationErrors('account_id');

    // A rand cashbook needs ZAR ticked under Other currencies used first.
    $this->postJson(cb($b, '/books'), ['name' => 'Rand book', 'currency' => 'ZAR'])->assertUnprocessable();
    $this->patchJson(cb($b), ['extra_currencies' => ['ZAR']])->assertOk()->assertJsonPath('data.currencies', ['USD', 'ZAR']);
    $rand = $this->postJson(cb($b, '/books'), ['name' => 'Rand book', 'currency' => 'ZAR'])->assertCreated()->assertJsonPath('data.currency', 'ZAR')->json('data.id');
    $randBook = Book::query()->where('ulid', $rand)->firstOrFail();

    cbEntry($user, $b, $randBook, ['account_id' => $zar, 'amount' => '1800', 'fx_rate' => '0.05'])->assertCreated()
        ->assertJsonPath('data.amount.currency', 'ZAR')
        ->assertJsonPath('data.base_amount_minor', 9000);
    // No account chosen and no rate known: it uses the rand account and still saves.
    cbEntry($user, $b, $randBook, ['type' => 'out', 'amount' => '300'])->assertCreated()
        ->assertJsonPath('data.amount.currency', 'ZAR')->assertJsonPath('data.base_amount_minor', 0);

    // Cashbook totals are in the cashbook's own currency, never converted.
    expect($randBook->fresh()->cached_in_minor)->toBe(180000)->and($randBook->fresh()->cached_out_minor)->toBe(30000);
    $this->getJson(cb($b, "/books/{$rand}/entries/summary"))->assertOk()->assertJsonPath('data.currency', 'ZAR')->assertJsonPath('data.net', 150000);

    // The currency is fixed once the cashbook has entries; ZAR cannot be unticked while it is used.
    $this->patchJson(cb($b, "/books/{$rand}"), ['currency' => 'USD'])->assertStatus(422)->assertJsonPath('code', 'currency_locked');
    $this->patchJson(cb($b), ['extra_currencies' => []])->assertStatus(422)->assertJsonPath('code', 'currency_in_use');

    // Moving an entry between currencies is refused.
    $id = cbEntry($user, $b, $book, ['amount' => '5'])->json('data.id');
    $this->postJson(cb($b, "/books/{$book->ulid}/entries/bulk"), ['action' => 'move', 'ids' => [$id], 'book_id' => $rand])->assertOk()
        ->assertJsonPath('data.processed', 0)->assertJsonPath('data.failed.0.id', $id);
});

it('gives cashbook settings: defaults for new entries', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $cat = $this->postJson(cb($b, '/categories'), ['name' => 'Fuel', 'kind' => 'out'])->assertCreated()->json('data.id');

    $this->patchJson(cb($b, "/books/{$book->ulid}"), ['name' => 'Shop', 'default_category_id' => $cat])->assertOk()
        ->assertJsonPath('data.default_category_id', $cat)->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.currency_locked', false);
    $this->patchJson(cb($b, "/books/{$book->ulid}"), ['default_category_id' => 'nope'])->assertUnprocessable();
});

// ---------------------------------------------------------------- aggregates, revisions, locking

it('keeps book and account totals in step and writes revisions', function () {
    [$user, $b, $book, $account] = cbOwner();

    $id = cbEntry($user, $b, $book, ['type' => 'in', 'amount' => '500'])->json('data.id');
    cbEntry($user, $b, $book, ['type' => 'out', 'amount' => '120.50']);

    $book->refresh();
    expect($book->cached_in_minor)->toBe(50000)->and($book->cached_out_minor)->toBe(12050)->and($book->cached_entries_count)->toBe(2)
        ->and($account->refresh()->cached_balance_minor)->toBe(37950);

    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary"))->assertOk()
        ->assertJsonPath('data.cash_in', 50000)->assertJsonPath('data.cash_out', 12050)->assertJsonPath('data.net', 37950)->assertJsonPath('data.count', 2);

    $this->getJson(cb($b, "/books/{$book->ulid}/entries/{$id}/revisions"))->assertOk()->assertJsonPath('data.0.action', 'created');
});

it('updates with an optimistic lock', function () {
    [$user, $b, $book, $account] = cbOwner();
    $id = cbEntry($user, $b, $book, ['amount' => '100'])->json('data.id');
    $url = cb($b, "/books/{$book->ulid}/entries/{$id}");

    $this->patchJson($url, ['version' => 1, 'amount' => '250', 'remarks' => 'corrected'])->assertOk()
        ->assertJsonPath('data.version', 2)->assertJsonPath('data.amount.amount_minor', 25000);
    expect($account->refresh()->cached_balance_minor)->toBe(25000);

    $this->patchJson($url, ['version' => 1, 'remarks' => 'stale'])->assertStatus(409);
    $this->patchJson($url, ['version' => 2, 'type' => 'out'])->assertOk();
    expect($account->refresh()->cached_balance_minor)->toBe(-25000);
});

it('requires the amount to be sent again when money fields change', function () {
    [$user, $b, $book] = cbOwner();
    $id = cbEntry($user, $b, $book)->json('data.id');

    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$id}"), ['version' => 1, 'fx_rate' => '2'])->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('soft deletes and restores inside the undo window only', function () {
    [$user, $b, $book, $account] = cbOwner();
    $id = cbEntry($user, $b, $book, ['amount' => '100'])->json('data.id');
    $url = cb($b, "/books/{$book->ulid}/entries/{$id}");

    $this->deleteJson($url)->assertNoContent();
    expect($account->refresh()->cached_balance_minor)->toBe(0)->and($book->refresh()->cached_entries_count)->toBe(0);
    $this->getJson($url)->assertNotFound();

    $this->postJson("{$url}/restore")->assertOk();
    expect($account->refresh()->cached_balance_minor)->toBe(10000);

    $this->deleteJson($url)->assertNoContent();
    Entry::withTrashed()->where('ulid', $id)->update(['deleted_at' => now()->subHours(3)]);
    $this->postJson("{$url}/restore")->assertUnprocessable()->assertJsonPath('code', 'undo_window_expired');
});

it('verifies the revision chain and detects tampering', function () {
    [$user, $b, $book] = cbOwner();
    $id = cbEntry($user, $b, $book)->json('data.id');
    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$id}"), ['version' => 1, 'remarks' => 'x']);
    cbEntry($user, $b, $book, ['amount' => '5']);

    $this->getJson(cb($b, '/audit/verify'))->assertOk()->assertJsonPath('data.valid', true)->assertJsonPath('data.checked', 3);

    $second = EntryRevision::query()->where('business_id', $b->id)->orderBy('id')->skip(1)->first();
    if (DB::getDriverName() === 'pgsql') {
        // Postgres refuses the edit outright (append-only trigger): stronger than detecting it afterwards.
        expect(fn () => DB::table('entry_revisions')->where('id', $second->id)->update(['changes' => json_encode(['after' => ['remarks' => 'forged']])]))->toThrow(QueryException::class);

        return;
    }

    DB::table('entry_revisions')->where('id', $second->id)->update(['changes' => json_encode(['after' => ['remarks' => 'forged']])]);

    $result = app(LedgerAuditVerifier::class)->verify($b);
    expect($result['valid'])->toBeFalse()->and($result['first_break_revision_id'])->toBe($second->id);
});

// ---------------------------------------------------------------- transfers

it('writes both legs of a transfer without touching income and expense totals', function () {
    [$user, $b, $book, $cash] = cbOwner();
    Sanctum::actingAs($user);
    $bank = MoneyAccount::create(['business_id' => $b->id, 'name' => 'Bank', 'kind' => 'bank', 'currency' => 'USD']);
    cbEntry($user, $b, $book, ['amount' => '1000']);

    $this->postJson(cb($b, '/transfers'), [
        'book_id' => $book->ulid, 'from_account_id' => $cash->ulid, 'to_account_id' => $bank->ulid, 'amount' => '400', 'fee' => '2',
    ])->assertCreated();

    expect($cash->refresh()->cached_balance_minor)->toBe(100000 - 40000 - 200)
        ->and($bank->refresh()->cached_balance_minor)->toBe(40000);

    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary"))->assertJsonPath('data.cash_in', 100000)->assertJsonPath('data.cash_out', 200);

    $leg = Entry::query()->forBusiness($b)->whereNotNull('transfer_id')->first();
    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$leg->ulid}"), ['version' => 1, 'remarks' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'transfer_entry');
    $this->deleteJson(cb($b, "/books/{$book->ulid}/entries/{$leg->ulid}"))->assertUnprocessable();

    $transferId = $this->getJson(cb($b, '/transfers'))->json('data.0.id');
    $this->deleteJson(cb($b, "/transfers/{$transferId}"))->assertNoContent();
    expect($cash->refresh()->cached_balance_minor)->toBe(100000)->and($bank->refresh()->cached_balance_minor)->toBe(0);
});

it('rejects a transfer to the same account', function () {
    [$user, $b, $book, $cash] = cbOwner();
    Sanctum::actingAs($user);

    $this->postJson(cb($b, '/transfers'), ['book_id' => $book->ulid, 'from_account_id' => $cash->ulid, 'to_account_id' => $cash->ulid, 'amount' => '5'])
        ->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
});

// ---------------------------------------------------------------- tenant isolation

it('hides another tenant completely', function () {
    [$userA, $a, $bookA, $accountA] = cbOwner();
    [$userB, $b, $bookB] = cbOwner();
    $entryA = cbEntry($userA, $a, $bookA)->json('data.id');

    Sanctum::actingAs($userB);
    $this->getJson(cb($a, '/books'))->assertNotFound();
    $this->getJson(cb($a, "/books/{$bookA->ulid}/entries"))->assertNotFound();
    $this->postJson(cb($a, "/books/{$bookA->ulid}/entries"), ['type' => 'in', 'amount' => '1'])->assertNotFound();

    $this->getJson(cb($b, "/books/{$bookA->ulid}"))->assertNotFound();
    $this->getJson(cb($b, "/books/{$bookB->ulid}/entries/{$entryA}"))->assertNotFound();
    $this->postJson(cb($b, "/books/{$bookB->ulid}/entries"), ['type' => 'in', 'amount' => '1', 'account_id' => $accountA->ulid])->assertUnprocessable();
    $this->postJson(cb($b, "/books/{$bookB->ulid}/entries"), ['type' => 'in', 'amount' => '1', 'category_id' => Category::query()->forBusiness($a)->first()->ulid])->assertUnprocessable();
    $this->patchJson(cb($b, "/accounts/{$accountA->ulid}"), ['name' => 'hijack'])->assertNotFound();
    expect($accountA->refresh()->name)->toBe('Cash');
});

it('does not let a filter reach another tenant', function () {
    [$userA, $a, $bookA] = cbOwner();
    [$userB, $b, $bookB] = cbOwner();
    $catA = Category::query()->forBusiness($a)->where('name', 'Sales')->first();
    cbEntry($userA, $a, $bookA, ['category_id' => $catA->ulid]);
    cbEntry($userB, $b, $bookB);

    Sanctum::actingAs($userB);
    $this->getJson(cb($b, "/books/{$bookB->ulid}/entries?categories[]={$catA->ulid}"))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(cb($b, "/books/{$bookB->ulid}/entries"))->assertOk()->assertJsonCount(1, 'data');
});

// ---------------------------------------------------------------- roles

it('limits employees to assigned books, their own entries and the edit window', function () {
    [$owner, $b, $book] = cbOwner();
    $other = Book::create(['business_id' => $b->id, 'name' => 'Private', 'created_by' => $owner->id]);
    $emp = cbMember($b, BusinessRole::from(BusinessRole::EMPLOYEE), $book);

    Sanctum::actingAs($emp);
    $this->getJson(cb($b, '/books'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.totals', null);
    $this->getJson(cb($b, "/books/{$other->ulid}"))->assertNotFound();
    $this->postJson(cb($b, "/books/{$other->ulid}/entries"), ['type' => 'in', 'amount' => '1'])->assertNotFound();
    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary"))->assertForbidden();
    $this->postJson(cb($b, '/books'), ['name' => 'Nope'])->assertForbidden();
    $this->postJson(cb($b, '/categories'), ['name' => 'Nope'])->assertForbidden();

    $mine = cbEntry($emp, $b, $book)->assertCreated()->json('data.id');
    $theirs = cbEntry($owner, $b, $book)->json('data.id');

    Sanctum::actingAs($emp);
    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$mine}"), ['version' => 1, 'remarks' => 'ok'])->assertOk();
    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$theirs}"), ['version' => 1, 'remarks' => 'no'])->assertForbidden();
    $this->deleteJson(cb($b, "/books/{$book->ulid}/entries/{$theirs}"))->assertForbidden();

    Entry::query()->where('ulid', $mine)->update(['created_at' => now()->subHours(25)]);
    $this->patchJson(cb($b, "/books/{$book->ulid}/entries/{$mine}"), ['version' => 2, 'remarks' => 'late'])->assertForbidden();
});

it('shows totals to an employee only when the book toggle is on', function () {
    [, $b, $book] = cbOwner();
    $emp = cbMember($b, BusinessRole::from(BusinessRole::EMPLOYEE), $book, totals: true);

    Sanctum::actingAs($emp);
    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary"))->assertOk();
    $this->getJson(cb($b, '/books'))->assertJsonPath('data.0.totals.net.amount_minor', 0);
});

it('stops a book-level viewer from adding entries', function () {
    [, $b, $book] = cbOwner();
    $viewer = cbMember($b, BusinessRole::from(BusinessRole::EMPLOYEE), $book, 'viewer');

    cbEntry($viewer, $b, $book)->assertForbidden();
});

it('lets an accountant work the ledger but not create books', function () {
    [, $b, $book] = cbOwner();
    $acc = cbMember($b, BusinessRole::from(BusinessRole::ACCOUNTANT));

    cbEntry($acc, $b, $book)->assertCreated();
    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary"))->assertOk();
    $this->postJson(cb($b, '/books'), ['name' => 'X'])->assertForbidden();
});

it('lets admins manage books', function () {
    [$owner, $b] = cbOwner();
    Sanctum::actingAs($owner);

    $id = $this->postJson(cb($b, '/books'), ['name' => 'December Expenses'])->assertCreated()->json('data.id');
    $this->postJson(cb($b, '/books'), ['name' => 'december expenses'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->patchJson(cb($b, "/books/{$id}"), ['name' => 'Dec'])->assertOk()->assertJsonPath('data.name', 'Dec');
    $this->postJson(cb($b, "/books/{$id}/archive"))->assertOk();
    cbEntry($owner, $b, Book::where('ulid', $id)->first())->assertUnprocessable()->assertJsonPath('code', 'book_archived');
    Sanctum::actingAs($owner);
    $this->postJson(cb($b, "/books/{$id}/unarchive"))->assertOk();
    $this->deleteJson(cb($b, "/books/{$id}"))->assertNoContent();
});

// ---------------------------------------------------------------- filter DSL, pagination

it('filters and paginates entries', function () {
    [$user, $b, $book] = cbOwner();
    $sales = Category::query()->forBusiness($b)->where('name', 'Sales')->first();
    cbEntry($user, $b, $book, ['type' => 'in', 'amount' => '100', 'category_id' => $sales->ulid, 'remarks' => 'Bread order']);
    cbEntry($user, $b, $book, ['type' => 'out', 'amount' => '40', 'remarks' => 'Fuel']);
    cbEntry($user, $b, $book, ['type' => 'in', 'amount' => '75.50', 'entry_at' => now()->subMonths(2)->toDateTimeString()]);
    $url = cb($b, "/books/{$book->ulid}/entries");

    $this->getJson($url)->assertOk()->assertJsonCount(3, 'data');
    $this->getJson("{$url}?types[]=out")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?categories[]=none")->assertJsonCount(2, 'data');
    $this->getJson("{$url}?categories[]={$sales->ulid}")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?q=bread")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?q=75.50")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?duration=this_month")->assertJsonCount(2, 'data');
    $this->getJson("{$url}?amount_min=5000&amount_max=8000")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?duration=custom&from=2000-01-01")->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson("{$url}?sort=amount&dir=asc")->assertJsonPath('data.0.amount.amount_minor', 4000);

    $first = $this->getJson("{$url}?limit=2")->assertJsonCount(2, 'data');
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->not->toBeNull();
    $next = $this->getJson("{$url}?limit=2&cursor={$cursor}")->assertJsonCount(1, 'data');
    expect($next->json('data.0.id'))->not->toBe($first->json('data.0.id'))->not->toBe($first->json('data.1.id'));
});

it('treats LIKE wildcards in search as plain text', function () {
    [$user, $b, $book] = cbOwner();
    cbEntry($user, $b, $book, ['remarks' => '50% deposit']);
    cbEntry($user, $b, $book, ['remarks' => 'something else']);

    $this->getJson(cb($b, "/books/{$book->ulid}/entries?q=%25"))->assertJsonCount(1, 'data');
});

// ---------------------------------------------------------------- reference data

it('creates contacts inline and validates their phone', function () {
    [$user, $b, $book] = cbOwner();

    $res = cbEntry($user, $b, $book, ['contact' => ['name' => 'Tendai', 'phone' => '+263771234567']])->assertCreated();
    expect($res->json('data.contact.name'))->toBe('Tendai');
    cbEntry($user, $b, $book, ['contact' => ['name' => 'tendai']])->assertCreated();
    expect(DB::table('contacts')->where('business_id', $b->id)->count())->toBe(1);

    $this->postJson(cb($b, '/contacts'), ['name' => 'Bad', 'phone' => '0771234567'])->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('enforces category rules and reassigns on delete', function () {
    [$user, $b, $book] = cbOwner();
    $sales = Category::query()->forBusiness($b)->where('name', 'Sales')->first();
    $rent = Category::query()->forBusiness($b)->where('name', 'Rent')->first();

    cbEntry($user, $b, $book, ['type' => 'out', 'category_id' => $sales->ulid])->assertUnprocessable()->assertJsonValidationErrors('category_id');
    $this->postJson(cb($b, '/categories'), ['name' => 'sales'])->assertUnprocessable();

    $l1 = $this->postJson(cb($b, '/categories'), ['name' => 'L1'])->json('data.id');
    $l2 = $this->postJson(cb($b, '/categories'), ['name' => 'L2', 'parent_id' => $l1])->assertCreated()->json('data.id');
    $l3 = $this->postJson(cb($b, '/categories'), ['name' => 'L3', 'parent_id' => $l2])->assertCreated()->json('data.id');
    $this->postJson(cb($b, '/categories'), ['name' => 'L4', 'parent_id' => $l3])->assertUnprocessable();

    cbEntry($user, $b, $book, ['type' => 'out', 'category_id' => $rent->ulid]);
    $this->deleteJson(cb($b, "/categories/{$rent->ulid}"))->assertUnprocessable()->assertJsonPath('code', 'category_in_use');
    $this->deleteJson(cb($b, "/categories/{$rent->ulid}?reassign_to={$l3}"))->assertNoContent();
    expect(Entry::query()->forBusiness($b)->first()->category_id)->toBe(Category::query()->forBusiness($b)->where('ulid', $l3)->value('id'));
});

it('validates custom fields', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $text = $this->postJson(cb($b, '/custom-fields'), ['label' => 'Invoice no', 'type' => 'text', 'required' => true])->assertCreated()->json('data.id');
    $pick = $this->postJson(cb($b, '/custom-fields'), ['label' => 'Region', 'type' => 'select', 'options' => ['North', 'South']])->assertCreated()->json('data.id');

    cbEntry($user, $b, $book)->assertUnprocessable()->assertJsonValidationErrors("custom.{$text}");
    cbEntry($user, $b, $book, ['custom' => [$text => 'INV-1', $pick => 'East']])->assertUnprocessable()->assertJsonValidationErrors("custom.{$pick}");
    cbEntry($user, $b, $book, ['custom' => [$text => 'INV-1', 'bogus' => 'x']])->assertUnprocessable();
    cbEntry($user, $b, $book, ['custom' => [$text => 'INV-1', $pick => 'South']])->assertCreated()->assertJsonPath("data.custom.{$pick}", 'South');
});

it('filters entries, totals and reports by tag and custom field values', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $tag = $this->postJson(cb($b, '/tags'), ['name' => 'Wedding 2027'])->assertCreated()->json('data.id');
    $inv = $this->postJson(cb($b, '/custom-fields'), ['label' => 'Invoice no', 'type' => 'text'])->assertCreated()->json('data.id');
    $region = $this->postJson(cb($b, '/custom-fields'), ['label' => 'Region', 'type' => 'select', 'options' => ['North', 'South']])->assertCreated()->json('data.id');
    $km = $this->postJson(cb($b, '/custom-fields'), ['label' => 'Km', 'type' => 'number'])->assertCreated()->json('data.id');
    $vat = $this->postJson(cb($b, '/custom-fields'), ['label' => 'VAT receipt', 'type' => 'checkbox'])->assertCreated()->json('data.id');

    cbEntry($user, $b, $book, ['amount' => '10', 'tag_ids' => [$tag], 'custom' => [$inv => 'INV-0042', $region => 'North', $km => 120, $vat => true]])->assertCreated();
    cbEntry($user, $b, $book, ['amount' => '20', 'custom' => [$inv => 'inv-0099', $region => 'South', $km => 80, $vat => false]])->assertCreated();
    cbEntry($user, $b, $book, ['amount' => '40'])->assertCreated();

    $amounts = fn (array $q) => collect($this->getJson(cb($b, "/books/{$book->ulid}/entries?".http_build_query($q)))->assertOk()->json('data'))
        ->pluck('amount.amount_minor')->sort()->values()->all();

    expect($amounts(['tags' => [$tag]]))->toBe([1000])
        ->and($amounts(['custom' => [$inv => 'inv-00']]))->toBe([1000, 2000])
        ->and($amounts(['custom' => [$inv => '0042']]))->toBe([1000])
        ->and($amounts(['custom' => [$region => 'South']]))->toBe([2000])
        ->and($amounts(['custom' => [$km => '120']]))->toBe([1000])
        ->and($amounts(['custom' => [$vat => 'yes']]))->toBe([1000])
        ->and($amounts(['custom' => [$vat => 'no']]))->toBe([2000, 4000])
        ->and($amounts(['custom' => [$region => 'North', $vat => 'no']]))->toBe([])
        ->and($amounts(['custom' => ['01unknownfield0000000000000' => 'x']]))->toBe([])
        ->and($amounts(['custom' => [$inv => '']]))->toBe([1000, 2000, 4000]);

    $this->getJson(cb($b, "/books/{$book->ulid}/entries/summary?".http_build_query(['custom' => [$region => 'South']])))
        ->assertOk()->assertJsonPath('data.cash_in', 2000);
    $this->getJson(cb($b, '/reports/preview?'.http_build_query(['type' => 'category_wise', 'book_id' => $book->ulid, 'tags' => [$tag]])))
        ->assertOk()->assertJsonPath('data.totals.count', 1);
});

// ---------------------------------------------------------------- bulk, duplicate

it('applies bulk actions and reports per-entry failures', function () {
    [$user, $b, $book] = cbOwner();
    $other = Book::create(['business_id' => $b->id, 'name' => 'Other', 'created_by' => $user->id]);
    $ids = [cbEntry($user, $b, $book)->json('data.id'), cbEntry($user, $b, $book)->json('data.id'), cbEntry($user, $b, $book)->json('data.id')];
    $url = cb($b, "/books/{$book->ulid}/entries/bulk");

    $this->postJson($url, ['action' => 'move', 'ids' => [$ids[0], 'nope'], 'book_id' => $other->ulid])->assertOk()
        ->assertJsonPath('data.processed', 1)->assertJsonPath('data.failed.0.id', 'nope');
    expect($book->refresh()->cached_entries_count)->toBe(2)->and($other->refresh()->cached_entries_count)->toBe(1);

    $sales = Category::query()->forBusiness($b)->where('name', 'Sales')->first();
    $this->postJson($url, ['action' => 'set_category', 'ids' => [$ids[1]], 'category_id' => $sales->ulid])->assertOk()->assertJsonPath('data.processed', 1);
    $this->postJson($url, ['action' => 'copy', 'ids' => [$ids[1]], 'book_id' => $other->ulid])->assertOk();
    $this->postJson($url, ['action' => 'delete', 'ids' => [$ids[1], $ids[2]]])->assertOk()->assertJsonPath('data.processed', 2);

    expect($book->refresh()->cached_entries_count)->toBe(0)->and($other->refresh()->cached_entries_count)->toBe(2);
});

it('duplicates a book with its entries', function () {
    [$user, $b, $book, $account] = cbOwner();
    cbEntry($user, $b, $book, ['amount' => '10']);
    cbEntry($user, $b, $book, ['amount' => '5', 'type' => 'out']);
    Sanctum::actingAs($user);

    $id = $this->postJson(cb($b, "/books/{$book->ulid}/duplicate"), ['name' => 'Copy', 'with_entries' => true])->assertCreated()->json('data.id');

    expect(Book::where('ulid', $id)->first()->cached_entries_count)->toBe(2)->and($account->refresh()->cached_balance_minor)->toBe(1000 - 500 + 1000 - 500);
});

// ---------------------------------------------------------------- reconcile command, idempotency, module

it('reports and fixes drift in cached totals', function () {
    [$user, $b, $book, $account] = cbOwner();
    cbEntry($user, $b, $book, ['amount' => '100']);
    Book::whereKey($book->id)->update(['cached_in_minor' => 1]);
    MoneyAccount::whereKey($account->id)->update(['cached_balance_minor' => 5]);

    $this->artisan('cashbooks:reconcile-balances')->assertFailed();
    $this->artisan('cashbooks:reconcile-balances --fix')->assertSuccessful();
    $this->artisan('cashbooks:reconcile-balances')->assertSuccessful();

    expect($book->refresh()->cached_in_minor)->toBe(10000)->and($account->refresh()->cached_balance_minor)->toBe(10000);
});

it('replays a repeated entry post with the same idempotency key', function () {
    [$user, $b, $book] = cbOwner();
    Sanctum::actingAs($user);
    $body = ['type' => 'in', 'amount' => '20'];

    $this->postJson(cb($b, "/books/{$book->ulid}/entries"), $body, ['Idempotency-Key' => 'key-00001'])->assertCreated();
    $this->postJson(cb($b, "/books/{$book->ulid}/entries"), $body, ['Idempotency-Key' => 'key-00001'])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

    expect(Entry::query()->forBusiness($b)->count())->toBe(1);
});

it('404s every cashbook route while the module is off', function () {
    [$user, $b] = cbOwner();
    app(ModuleManager::class)->setEnabled('cashbooks', false);
    Sanctum::actingAs($user);

    $this->getJson(cb($b, '/books'))->assertNotFound();
    $this->getJson(cb($b))->assertOk();
});

it('puts every tenant route behind business.member', function () {
    $missing = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => str_contains($r->uri(), '{business}'))
        ->reject(fn ($r) => in_array('business.member', $r->gatherMiddleware(), true))
        ->map(fn ($r) => $r->uri())->all();

    expect($missing)->toBe([]);
});
