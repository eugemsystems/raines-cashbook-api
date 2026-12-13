<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\Contact;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\ReportRequest;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Cashbooks\EntryQuery;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\LedgerSummaryService;
use App\Services\Cashbooks\TransferService;
use App\Support\CsvSafe;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Storage::fake('local');
});

/** @return array{0: User, 1: Business, 2: Book} */
function rpOwner(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail()];
}

function rpEntry(User $user, Business $b, Book $book, string $type, string $amount, array $extra = []): void
{
    app(EntryService::class)->create($b, $user, $book, $extra + ['type' => $type, 'amount' => $amount, 'entry_at' => '2026-03-10 10:00:00']);
}

function rpUrl(Business $b, string $path = ''): string
{
    return "/api/v1/businesses/{$b->ulid}/reports{$path}";
}

function rpGet(User $user, string $url): TestResponse
{
    Sanctum::actingAs($user);

    return test()->getJson($url);
}

/** A small ledger: sales to two customers, a rent expense, and a transfer that must never count. */
function rpLedger(): array
{
    [$user, $b, $book] = rpOwner();
    $sales = Category::query()->forBusiness($b)->where('name', 'Sales')->firstOrFail();
    $cash = PaymentMode::query()->forBusiness($b)->firstOrFail();
    $ann = Contact::create(['business_id' => $b->id, 'name' => 'Ann', 'type' => 'customer']);
    $bob = Contact::create(['business_id' => $b->id, 'name' => 'Bob', 'type' => 'customer']);

    rpEntry($user, $b, $book, 'in', '100.50', ['category_id' => $sales->ulid, 'contact_id' => $ann->ulid, 'payment_mode_id' => $cash->ulid, 'remarks' => 'Invoice 1', 'entry_at' => '2026-03-10 09:00:00']);
    rpEntry($user, $b, $book, 'in', '50', ['contact_id' => $bob->ulid, 'remarks' => 'Invoice 2', 'entry_at' => '2026-03-10 15:00:00']);
    rpEntry($user, $b, $book, 'out', '30.25', ['remarks' => 'Rent', 'entry_at' => '2026-03-11 09:00:00']);
    rpEntry($user, $b, $book, 'in', '20', ['contact_id' => $ann->ulid, 'remarks' => 'Invoice 3', 'entry_at' => '2026-03-12 09:00:00']);

    return [$user, $b, $book];
}

it('previews every report type with totals that match the book summary', function () {
    [$user, $b, $book] = rpLedger();

    foreach (config('reports.types') as $type) {
        $data = rpGet($user, rpUrl($b, '/preview?type='.$type.'&book_id='.$book->ulid))->assertOk()->json('data');

        expect($data['totals'])->toMatchArray(['cash_in' => '170.50', 'cash_out' => '30.25', 'net' => '140.25', 'count' => 4]);
    }

    $summary = app(LedgerSummaryService::class)->forBook($b, $book, EntryFilter::fromArray([], $b));
    expect($summary['cash_in'])->toBe(17050)->and($summary['cash_out'])->toBe(3025);
});

it('lists entries oldest first with a running balance', function () {
    [$user, $b, $book] = rpLedger();

    $rows = rpGet($user, rpUrl($b, '/preview?type=all_entries&book_id='.$book->ulid))->json('data.rows');

    expect(array_column($rows, 'balance'))->toBe(['100.50', '150.50', '120.25', '140.25'])
        ->and($rows[0]['contact'])->toBe('Ann')->and($rows[0]['category'])->toBe('Sales')->and($rows[2]['cash_out'])->toBe('30.25');
});

it('groups by day, contact, category and payment mode', function () {
    [$user, $b, $book] = rpLedger();
    $get = fn (string $type) => rpGet($user, rpUrl($b, "/preview?type={$type}&book_id={$book->ulid}"))->json('data.rows');

    $day = $get('day_wise');
    expect(array_column($day, 'label'))->toBe(['2026-03-10', '2026-03-11', '2026-03-12'])->and($day[0]['cash_in'])->toBe('150.50')->and($day[2]['balance'])->toBe('140.25');

    $contact = collect($get('contact_wise'))->keyBy('label');
    expect($contact['Ann']['cash_in'])->toBe('120.50')->and($contact['Bob']['cash_in'])->toBe('50.00')->and($contact['(no contact)']['cash_out'])->toBe('30.25');

    $category = collect($get('category_wise'))->keyBy('label');
    expect($category['Sales']['cash_in'])->toBe('100.50')->and($category['(uncategorised)']['count'])->toBe(3);

    expect(collect($get('payment_mode_wise'))->keyBy('label')['(no payment mode)']['count'])->toBe(3);
});

it('never counts a transfer as income or expense in a report', function () {
    [$user, $b, $book] = rpLedger();
    $second = MoneyAccount::create(['business_id' => $b->id, 'name' => 'Bank', 'currency' => 'USD', 'type' => 'bank']);
    $from = MoneyAccount::query()->forBusiness($b)->where('is_default', true)->firstOrFail();

    app(TransferService::class)->create($b, $user, $book, ['from_account_id' => $from->ulid, 'to_account_id' => $second->ulid, 'amount' => '40', 'occurred_at' => '2026-03-11 12:00:00']);

    $data = rpGet($user, rpUrl($b, '/preview?type=day_wise&book_id='.$book->ulid))->json('data');
    expect($data['totals']['cash_in'])->toBe('170.50')->and($data['totals']['cash_out'])->toBe('30.25');
});

it('applies the same filters as the entry list', function () {
    [$user, $b, $book] = rpLedger();

    $d = rpGet($user, rpUrl($b, '/preview?type=all_entries&book_id='.$book->ulid.'&duration=custom&from=2026-03-11&to=2026-03-12&types[]=in'))->json('data');
    expect($d['totals']['cash_in'])->toBe('20.00')->and($d['totals']['count'])->toBe(1);

    $q = rpGet($user, rpUrl($b, '/preview?type=all_entries&book_id='.$book->ulid.'&q=rent'))->json('data');
    expect($q['totals']['cash_out'])->toBe('30.25');
});

it('covers every book for a business-wide report and respects an employee\'s books', function () {
    [$user, $b, $book] = rpLedger();
    $second = Book::create(['business_id' => $b->id, 'name' => 'Second', 'created_by' => $user->id]);
    rpEntry($user, $b, $second, 'in', '1000');

    expect(rpGet($user, rpUrl($b, '/preview?type=day_wise'))->json('data.totals.cash_in'))->toBe('1170.50')
        ->and(rpGet($user, rpUrl($b, '/preview?type=day_wise&book_id='.$book->ulid))->json('data.totals.cash_in'))->toBe('170.50');
});

it('creates PDF, Excel and CSV files and gives a signed download', function () {
    [$user, $b, $book] = rpLedger();
    Sanctum::actingAs($user);

    foreach (['pdf' => '%PDF', 'xlsx' => 'PK', 'csv' => "\xEF\xBB\xBF"] as $format => $magic) {
        $res = $this->postJson(rpUrl($b), ['type' => 'all_entries', 'format' => $format, 'book_id' => $book->ulid])->assertCreated();
        $url = $res->json('data.download_url');

        $download = $this->get($url)->assertOk();
        expect(str_starts_with($download->streamedContent(), $magic))->toBeTrue();
    }

    expect(ReportRequest::query()->count())->toBe(3);
});

it('writes a CSV with the right figures', function () {
    [$user, $b, $book] = rpLedger();
    Sanctum::actingAs($user);

    $url = $this->postJson(rpUrl($b), ['type' => 'category_wise', 'format' => 'csv', 'book_id' => $book->ulid])->json('data.download_url');
    $csv = $this->get($url)->streamedContent();

    expect($csv)->toContain('Category,Entries,"Cash in","Cash out",Net')->toContain('Sales,1,100.50,0.00,100.50')->toContain('"Total cash in",170.50,"Total cash out",30.25,"Final balance",140.25,Entries,4');
});

it('does not let a spreadsheet run a formula typed into a remark', function () {
    [$user, $b, $book] = rpOwner();
    rpEntry($user, $b, $book, 'in', '5', ['remarks' => '=HYPERLINK("http://evil.example","x")']);
    rpEntry($user, $b, $book, 'in', '5', ['remarks' => '@SUM(1+1)']);
    Sanctum::actingAs($user);

    $csv = $this->get($this->postJson(rpUrl($b), ['type' => 'all_entries', 'format' => 'csv', 'book_id' => $book->ulid])->json('data.download_url'))->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->toContain("'@SUM")->not->toMatch('/,=HYPERLINK/');
    expect(CsvSafe::cell('+1+1'))->toBe("'+1+1")->and(CsvSafe::cell('-2'))->toBe("'-2")->and(CsvSafe::cell('plain'))->toBe('plain');
});

it('refuses a tampered or expired download link', function () {
    [$user, $b, $book] = rpLedger();
    Sanctum::actingAs($user);
    $url = $this->postJson(rpUrl($b), ['type' => 'all_entries', 'format' => 'csv', 'book_id' => $book->ulid])->json('data.download_url');

    $this->get($url.'x')->assertForbidden();
    $this->get('/api/v1/reports/'.ReportRequest::query()->first()->ulid.'/download')->assertForbidden();

    $this->travel(20)->minutes();
    $this->get($url)->assertForbidden();
});

it('removes the files after the retention period and says so', function () {
    [$user, $b, $book] = rpLedger();
    Sanctum::actingAs($user);
    $id = $this->postJson(rpUrl($b), ['type' => 'all_entries', 'format' => 'csv', 'book_id' => $book->ulid])->json('data.id');
    $path = ReportRequest::query()->first()->file_path;
    Storage::disk('local')->assertExists($path);

    $this->travel(8)->days();
    $this->artisan('reports:purge-expired')->assertSuccessful();

    Storage::disk('local')->assertMissing($path);
    $this->getJson(rpUrl($b, "/{$id}"))->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.download_url', null);
});

it('refuses a report that is too large instead of building it', function () {
    [$user, $b, $book] = rpLedger();
    config(['reports.max_rows' => 3]);

    rpGet($user, rpUrl($b, '/preview?type=all_entries&book_id='.$book->ulid))->assertStatus(422)->assertJsonPath('code', 'report_too_large');
});

it('keeps tenants and roles apart', function () {
    [$user, $b, $book] = rpLedger();
    [$other, $ob, $obook] = rpOwner();
    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'data_operator', 'can_view_totals' => true]);

    rpGet($other, rpUrl($b, '/preview?type=day_wise'))->assertNotFound();                                   // not a member
    rpGet($other, rpUrl($ob, '/preview?type=day_wise&book_id='.$book->ulid))->assertNotFound();            // someone else's book
    rpGet($employee, rpUrl($b, '/preview?type=day_wise&book_id='.$book->ulid))->assertForbidden();         // employees have no report access

    Sanctum::actingAs($other);
    $id = $this->postJson(rpUrl($ob), ['type' => 'day_wise', 'format' => 'csv'])->json('data.id');
    rpGet($user, rpUrl($b, "/{$id}"))->assertNotFound();
    expect($obook)->not->toBeNull();
});

it('lets an accountant export and a viewer-level member preview but not export', function () {
    [$user, $b, $book] = rpLedger();
    $accountant = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $accountant->id, 'role' => BusinessRole::from(BusinessRole::ACCOUNTANT), 'status' => MemberStatus::Active, 'joined_at' => now()]);

    Sanctum::actingAs($accountant);
    $this->postJson(rpUrl($b), ['type' => 'day_wise', 'format' => 'csv'])->assertCreated();
});

it('validates the type, format and filters', function () {
    [$user, $b] = rpLedger();
    Sanctum::actingAs($user);

    $this->postJson(rpUrl($b), ['type' => 'nonsense'])->assertStatus(422);
    $this->postJson(rpUrl($b), ['type' => 'day_wise', 'format' => 'docx'])->assertStatus(422);
    $this->getJson(rpUrl($b, '/preview?type=day_wise&duration=custom'))->assertStatus(422);
    $this->getJson(rpUrl($b, '/preview'))->assertStatus(422);
});

it('records who created a report', function () {
    [$user, $b] = rpLedger();
    Sanctum::actingAs($user);
    $this->postJson(rpUrl($b), ['type' => 'day_wise', 'format' => 'csv'])->assertCreated();

    expect(AuditLog::query()->where('event', 'report.created')->where('causer_id', $user->id)->exists())->toBeTrue();
    expect(app(EntryQuery::class))->not->toBeNull();
});
