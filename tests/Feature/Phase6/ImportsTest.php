<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\ImportBatch;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\LedgerSummaryService;
use App\Services\Imports\ImportService;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as ImXlsxWriter;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Storage::fake('local');
});

/** @return array{0: User, 1: Business, 2: Book} */
function imOwner(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail()];
}

/** @return array{cash_in: int, cash_out: int, net: int, count: int, currency: string} */
function imSummary(Business $b, Book $book): array
{
    return app(LedgerSummaryService::class)->forBook($b, $book->fresh(), EntryFilter::fromArray([], $b));
}

function imUrl(Business $b, string $path = ''): string
{
    return "/api/v1/businesses/{$b->ulid}/imports{$path}";
}

function imCsv(array $rows, array $header = ['Date', 'Type', 'Amount', 'Remarks', 'Contact', 'Category', 'Payment mode']): UploadedFile
{
    $lines = array_map(fn (array $r): string => implode(',', array_map(fn ($c): string => '"'.str_replace('"', '""', (string) $c).'"', $r)), [$header, ...$rows]);

    return UploadedFile::fake()->createWithContent('import.csv', implode("\n", $lines)."\n");
}

function imUpload(User $user, Business $b, ?Book $book, UploadedFile $file, string $kind = 'entries'): TestResponse
{
    Sanctum::actingAs($user);

    return test()->postJson(imUrl($b), ['kind' => $kind, 'book_id' => $book?->ulid, 'file' => $file]);
}

/** Upload, accept the guessed mapping, validate. Returns the batch id. */
function imValidated(User $user, Business $b, Book $book, array $rows, array $options = []): string
{
    $id = imUpload($user, $b, $book, imCsv($rows))->assertCreated()->json('data.id');
    test()->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['date' => 'Date', 'type' => 'Type', 'amount' => 'Amount', 'remarks' => 'Remarks', 'contact' => 'Contact', 'category' => 'Category', 'payment_mode' => 'Payment mode'], 'options' => $options + ['date_format' => 'Y-m-d']])->assertOk();
    test()->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(202);

    return $id;
}

it('uploads a CSV, guesses the mapping and shows headers and a sample', function () {
    [$user, $b, $book] = imOwner();

    $res = imUpload($user, $b, $book, imCsv([['2026-01-05', 'in', '100.00', 'Sale', '', '', ''], ['2026-01-06', 'out', '40', 'Rent', '', '', '']]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'uploaded')
        ->assertJsonPath('data.rows.total', 2)
        ->assertJsonPath('data.mapping.date', 'Date')
        ->assertJsonPath('data.mapping.amount', 'Amount')
        ->assertJsonPath('data.mapping.payment_mode', 'Payment mode');

    expect($res->json('data.headers'))->toBe(['Date', 'Type', 'Amount', 'Remarks', 'Contact', 'Category', 'Payment mode'])
        ->and($res->json('data.sample'))->toHaveCount(2);
});

it('reads a JSON file (a list, or an object holding one) the same way', function () {
    [$user, $b, $book] = imOwner();
    $json = '{"data":[{"date":"2026-01-05","type":"in","amount":"100.00","remarks":"Sale"},{"date":"2026-01-06","type":"out","amount":40,"contact":"Moyo"}]}';

    $res = imUpload($user, $b, $book, UploadedFile::fake()->createWithContent('entries.json', $json))
        ->assertCreated()
        ->assertJsonPath('data.rows.total', 2)
        ->assertJsonPath('data.mapping.date', 'date')
        ->assertJsonPath('data.mapping.amount', 'amount');

    expect($res->json('data.headers'))->toBe(['date', 'type', 'amount', 'remarks', 'contact']);
});

it('reads an Excel file the same way', function () {
    [$user, $b, $book] = imOwner();
    $path = sys_get_temp_dir().'/im-'.uniqid().'.xlsx';
    $w = new ImXlsxWriter;
    $w->openToFile($path);
    $w->addRow(Row::fromValues(['Date', 'Type', 'Amount']));
    $w->addRow(Row::fromValues(['2026-02-01', 'in', 250.5]));
    $w->addRow(Row::fromValues(['2026-02-02', 'out', 50]));
    $w->close();

    $id = imUpload($user, $b, $book, new UploadedFile($path, 'sheet.xlsx', null, null, true))->assertCreated()->assertJsonPath('data.rows.total', 2)->json('data.id');
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['date' => 'Date', 'type' => 'Type', 'amount' => 'Amount'], 'options' => ['date_format' => 'Y-m-d']])->assertOk();
    $this->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(202);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);

    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.status', 'done')->assertJsonPath('data.rows.imported', 2);
    expect(imSummary($b, $book)['net'])->toBe(20050);
    @unlink($path);
});

it('validates rows, reports per-row problems and imports only the valid ones with correct totals', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [
        ['2026-01-05', 'in', '100.00', 'Sale', '', '', ''],
        ['2026-01-06', 'out', '40.25', 'Rent', '', '', ''],
        ['not a date', 'in', '10', '', '', '', ''],
        ['2026-01-07', 'sideways', '10', '', '', '', ''],
        ['2026-01-08', 'in', 'abc', '', '', '', ''],
        ['2026-01-09', 'in', '0', '', '', '', ''],
    ]);

    $this->getJson(imUrl($b, "/{$id}"))
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.rows.valid', 2)
        ->assertJsonPath('data.rows.errors', 4)
        ->assertJsonPath('data.has_errors_file', true);

    $errors = $this->get(imUrl($b, "/{$id}/errors"))->assertOk()->getContent();
    expect($errors)->toContain('Row')->toContain('does not match the chosen format')->toContain('not recognised');

    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.status', 'done')->assertJsonPath('data.rows.imported', 2);

    $totals = imSummary($b, $book);
    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(2)
        ->and(Entry::query()->where('book_id', $book->id)->where('source', 'import')->count())->toBe(2)
        ->and(Entry::query()->where('book_id', $book->id)->whereNotNull('import_batch_id')->count())->toBe(2);
    expect(Entry::query()->where('book_id', $book->id)->sum('amount_minor'))->toEqual(14025);
    expect($totals['net'])->toBe(5975)->and($totals['cash_in'])->toBe(10000)->and($totals['cash_out'])->toBe(4025);
});

it('supports separate cash in and cash out columns, day-first dates and negative amounts', function () {
    [$user, $b, $book] = imOwner();
    $id = imUpload($user, $b, $book, imCsv([['15/01/2026', '300', ''], ['16/01/2026', '', '120.50'], ['17/01/2026', '5', '5']], ['Date', 'Cash In', 'Cash Out']))->assertCreated()
        ->assertJsonPath('data.mapping.amount_in', 'Cash In')->json('data.id');
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['date' => 'Date', 'amount_in' => 'Cash In', 'amount_out' => 'Cash Out'], 'options' => ['date_format' => 'd/m/Y']])->assertOk();
    $this->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(202);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.valid', 2)->assertJsonPath('data.rows.errors', 1);
    $this->postJson(imUrl($b, "/{$id}/commit"));
    $in = Entry::query()->where('book_id', $book->id)->where('type', 1)->sum('amount_minor');
    $out = Entry::query()->where('book_id', $book->id)->where('type', 2)->sum('amount_minor');
    expect([(int) $in, (int) $out])->toBe([30000, 12050]);

    $id2 = imUpload($user, $b, $book, imCsv([['2026-03-01', '-75.00'], ['2026-03-02', '20']], ['Date', 'Amount']))->json('data.id');
    $this->putJson(imUrl($b, "/{$id2}/mapping"), ['mapping' => ['date' => 'Date', 'amount' => 'Amount']])->assertOk();
    $this->postJson(imUrl($b, "/{$id2}/validate"));
    $this->postJson(imUrl($b, "/{$id2}/commit"));
    expect((int) Entry::query()->where('import_batch_id', ImportBatch::query()->where('ulid', $id2)->value('id'))->where('type', 2)->sum('amount_minor'))->toBe(7500);
});

it('creates missing contacts, categories and payment modes only when asked, and removes them on undo', function () {
    [$user, $b, $book] = imOwner();
    $rows = [['2026-01-05', 'in', '100', 'Sale', 'Brand New Customer', 'Brand New Category', 'Brand New Mode']];

    $strict = imValidated($user, $b, $book, $rows);
    $this->getJson(imUrl($b, "/{$strict}"))->assertJsonPath('data.rows.valid', 0)->assertJsonPath('data.rows.errors', 1)->assertJsonPath('data.status', 'failed');
    expect($this->get(imUrl($b, "/{$strict}/errors"))->getContent())->toContain('does not exist');

    $id = imValidated($user, $b, $book, $rows, ['create_missing' => true]);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.valid', 1)->assertJsonPath('data.will_create.contacts.0', 'Brand New Customer');
    $this->postJson(imUrl($b, "/{$id}/commit"));

    $entry = Entry::query()->where('book_id', $book->id)->firstOrFail();
    expect(Contact::query()->forBusiness($b)->where('name', 'Brand New Customer')->exists())->toBeTrue()
        ->and($entry->contact_id)->not->toBeNull()->and($entry->category_id)->not->toBeNull()->and($entry->payment_mode_id)->not->toBeNull();

    $this->deleteJson(imUrl($b, "/{$id}"))->assertOk()->assertJsonPath('data.status', 'undone');
    expect(Contact::query()->forBusiness($b)->where('name', 'Brand New Customer')->exists())->toBeFalse()
        ->and(Category::query()->forBusiness($b)->where('name', 'Brand New Category')->exists())->toBeFalse()
        ->and(PaymentMode::query()->forBusiness($b)->where('name', 'Brand New Mode')->exists())->toBeFalse();
});

it('rejects a category that does not fit the entry type', function () {
    [$user, $b, $book] = imOwner();
    Category::create(['business_id' => $b->id, 'name' => 'Salary', 'kind' => 'out']);
    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '100', '', '', 'Salary', '']]);

    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.errors', 1);
    expect($this->get(imUrl($b, "/{$id}/errors"))->getContent())->toContain('is not for cash in');
});

it('flags rows that already exist and skips them by default, or keeps them on request', function () {
    [$user, $b, $book] = imOwner();
    app(EntryService::class)->create($b, $user, $book, ['type' => 'in', 'amount' => '100.00', 'entry_at' => '2026-01-05', 'remarks' => 'Sale']);
    $rows = [['2026-01-05', 'in', '100.00', 'sale', '', '', ''], ['2026-01-05', 'in', '100.00', 'Different', '', '', '']];

    $id = imValidated($user, $b, $book, $rows);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.duplicates', 1);
    $this->postJson(imUrl($b, "/{$id}/commit"));
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.imported', 1)->assertJsonPath('data.rows.skipped', 1);

    $keep = imValidated($user, $b, $book, [['2026-01-05', 'in', '100.00', 'Sale', '', '', '']], ['skip_duplicates' => false]);
    $this->postJson(imUrl($b, "/{$keep}/commit"));
    $this->getJson(imUrl($b, "/{$keep}"))->assertJsonPath('data.rows.imported', 1);
});

it('is idempotent: committing a finished import again changes nothing', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '100', '', '', '', '']]);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(422);

    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(1);
});

it('resumes a half-finished commit from where it stopped without duplicating rows', function () {
    config(['reports.import.chunk' => 3]);
    [$user, $b, $book] = imOwner();
    $rows = array_map(fn (int $i): array => ['2026-01-'.str_pad((string) (($i % 27) + 1), 2, '0', STR_PAD_LEFT), 'in', (string) ($i + 1), "Row {$i}", '', '', ''], range(0, 9));
    $id = imValidated($user, $b, $book, $rows);
    $batch = ImportBatch::query()->where('ulid', $id)->firstOrFail();

    // Simulate a crash after the first chunk: 3 rows are in, the batch says so.
    $service = app(ImportService::class);
    config(['reports.import.chunk' => 3]);
    $first = array_slice(file(Storage::disk('local')->path("imports/{$b->id}/{$batch->ulid}.rows.jsonl")), 0, 3);

    foreach ($first as $line) {
        $d = json_decode($line, true);
        app(EntryService::class)->create($b, $user, $book, ['type' => $d['type'], 'amount' => $d['amount'], 'entry_at' => $d['date'], 'remarks' => $d['remarks'], 'import_batch_id' => $batch->id], null, 'import');
    }

    $batch->update(['status' => 'importing', 'committed_through' => 3, 'imported_rows' => 3, 'created' => ['contacts' => [], 'categories' => [], 'payment_modes' => []]]);
    $service->commit($batch->fresh(), $user);

    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(10)
        ->and(ImportBatch::query()->find($batch->id)->status)->toBe('done')
        ->and(ImportBatch::query()->find($batch->id)->imported_rows)->toBe(10);
});

it('undoes a committed import completely and leaves earlier entries alone', function () {
    [$user, $b, $book] = imOwner();
    app(EntryService::class)->create($b, $user, $book, ['type' => 'in', 'amount' => '500', 'entry_at' => '2025-12-01']);
    $before = imSummary($b, $book);

    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '100', 'a', '', '', ''], ['2026-01-06', 'out', '30', 'b', '', '', '']]);
    $this->postJson(imUrl($b, "/{$id}/commit"));
    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(3);

    $this->deleteJson(imUrl($b, "/{$id}"))->assertOk()->assertJsonPath('data.status', 'undone');

    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(1)
        ->and(imSummary($b, $book))->toEqual($before);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(422);
});

it('cancels an import that was never committed', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '100', '', '', '', '']]);

    $this->deleteJson(imUrl($b, "/{$id}"))->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(0);
});

it('imports contacts, skipping names that already exist, and undoes them', function () {
    [$user, $b] = imOwner();
    Contact::create(['business_id' => $b->id, 'name' => 'Existing One', 'type' => 'customer']);

    $id = imUpload($user, $b, null, imCsv([['New Person', '+263 77 123 4567', 'supplier'], ['existing one', '', ''], ['Bad Phone', '0771234567', ''], ['', '+263771111111', '']], ['Name', 'Phone', 'Type']), 'contacts')
        ->assertCreated()->assertJsonPath('data.mapping.name', 'Name')->json('data.id');
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['name' => 'Name', 'phone' => 'Phone', 'type' => 'Type']])->assertOk();
    $this->postJson(imUrl($b, "/{$id}/validate"));
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.valid', 2)->assertJsonPath('data.rows.errors', 2)->assertJsonPath('data.rows.duplicates', 1);
    $this->postJson(imUrl($b, "/{$id}/commit"));

    $new = Contact::query()->forBusiness($b)->where('name', 'New Person')->firstOrFail();
    expect($new->phone_e164)->toBe('+263771234567')->and($new->type)->toBe('supplier')
        ->and(Contact::query()->forBusiness($b)->count())->toBe(2);

    $this->deleteJson(imUrl($b, "/{$id}"))->assertOk();
    expect(Contact::query()->forBusiness($b)->pluck('name')->all())->toBe(['Existing One']);
});

it('neutralises formulas in the downloadable errors file', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [['2026-01-05', '=HYPERLINK("http://evil")', '10', '', '', '', '']]);

    $csv = $this->get(imUrl($b, "/{$id}/errors"))->getContent();
    expect($csv)->not->toMatch('/(^|,)"?=HYPERLINK/m');
});

it('stores formula-looking remarks as plain text and exports them safely', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '10', '=1+1', '', '', '']]);
    $this->postJson(imUrl($b, "/{$id}/commit"));

    expect(Entry::query()->where('book_id', $book->id)->value('remarks'))->toBe('=1+1');

    $res = $this->postJson("/api/v1/businesses/{$b->ulid}/reports", ['type' => 'all_entries', 'format' => 'csv', 'book_id' => $book->ulid])->assertCreated();
    $csv = $this->get($res->json('data.download_url'))->streamedContent();
    expect($csv)->toContain("'=1+1");
});

it('refuses oversize, empty and wrong-type files', function () {
    [$user, $b, $book] = imOwner();
    config(['reports.import.default_max_rows' => 3]);

    imUpload($user, $b, $book, imCsv(array_fill(0, 4, ['2026-01-05', 'in', '1', '', '', '', ''])))->assertStatus(422)->assertJsonPath('code', 'import_too_large');
    imUpload($user, $b, $book, UploadedFile::fake()->createWithContent('e.csv', "Date,Amount\n"))->assertStatus(422)->assertJsonPath('code', 'import_empty');
    imUpload($user, $b, $book, UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4'))->assertStatus(422);
    expect(ImportBatch::query()->count())->toBe(0);
});

it('requires the date and an amount in the mapping, and unknown columns are rejected', function () {
    [$user, $b, $book] = imOwner();
    $id = imUpload($user, $b, $book, imCsv([['2026-01-05', 'in', '1', '', '', '', '']]))->json('data.id');

    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['amount' => 'Amount']])->assertStatus(422)->assertJsonValidationErrors(['mapping.date']);
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['date' => 'Nope', 'amount' => 'Amount']])->assertStatus(422)->assertJsonValidationErrors(['mapping.date']);
    $this->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(422);
});

it('keeps imports inside the tenant', function () {
    [$user, $b, $book] = imOwner();
    [$other, $ob, $obook] = imOwner();
    $id = imValidated($user, $b, $book, [['2026-01-05', 'in', '1', '', '', '', '']]);

    Sanctum::actingAs($other);
    $this->getJson(imUrl($ob, "/{$id}"))->assertNotFound();
    $this->getJson(imUrl($b, "/{$id}"))->assertNotFound(); // not a member of that business
    $this->postJson(imUrl($ob), ['kind' => 'entries', 'book_id' => $book->ulid, 'file' => imCsv([['2026-01-05', 'in', '1', '', '', '', '']])])->assertNotFound();
});

it('lets only members with data.import import', function () {
    [$user, $b, $book] = imOwner();
    $accountant = User::factory()->create();
    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $accountant->id, 'role' => BusinessRole::from(BusinessRole::ACCOUNTANT), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);

    foreach ([$accountant, $employee] as $m) {
        BookMember::create(['book_id' => $book->id, 'user_id' => $m->id, 'role' => 'data_operator', 'can_view_totals' => true]);
    }

    imUpload($accountant, $b, $book, imCsv([['2026-01-05', 'in', '1', '', '', '', '']]))->assertForbidden();
    imUpload($employee, $b, $book, imCsv([['2026-01-05', 'in', '1', '', '', '', '']]))->assertForbidden();
    imUpload($user, $b, $book, imCsv([['2026-01-05', 'in', '1', '', '', '', '']]))->assertCreated();
});

it('serves downloadable sample templates', function () {
    [$user, $b] = imOwner();
    Sanctum::actingAs($user);

    $this->get(imUrl($b, '/templates/entries'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($this->get(imUrl($b, '/templates/contacts'))->getContent())->toContain('Name,Phone,Type');
    $this->get(imUrl($b, '/templates/other'))->assertNotFound();
});

it('imports a large file in chunks and undoes it', function () {
    $rows = (int) (getenv('IMPORT_TEST_ROWS') ?: 3000);
    config(['reports.import.default_max_rows' => 200000]);
    [$user, $b, $book] = imOwner();

    $lines = [];

    for ($i = 0; $i < $rows; $i++) {
        $lines[] = sprintf('2026-%02d-%02d,%s,%d.%02d,Row %d', ($i % 12) + 1, ($i % 27) + 1, $i % 3 === 0 ? 'out' : 'in', ($i % 900) + 1, $i % 100, $i);
    }

    $file = UploadedFile::fake()->createWithContent('big.csv', "Date,Type,Amount,Remarks\n".implode("\n", $lines)."\n");
    $id = imUpload($user, $b, $book, $file)->assertCreated()->assertJsonPath('data.rows.total', $rows)->json('data.id');
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => ['date' => 'Date', 'type' => 'Type', 'amount' => 'Amount', 'remarks' => 'Remarks'], 'options' => ['date_format' => 'Y-m-d']])->assertOk();
    $this->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(202);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.rows.valid', $rows)->assertJsonPath('data.rows.errors', 0);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);
    $this->getJson(imUrl($b, "/{$id}"))->assertJsonPath('data.status', 'done')->assertJsonPath('data.rows.imported', $rows);

    $summary = imSummary($b, $book);
    $in = (int) Entry::query()->where('book_id', $book->id)->where('type', 1)->sum('amount_minor');
    $out = (int) Entry::query()->where('book_id', $book->id)->where('type', 2)->sum('amount_minor');
    expect(Entry::query()->where('book_id', $book->id)->count())->toBe($rows)
        ->and($summary['cash_in'])->toBe($in)->and($summary['cash_out'])->toBe($out);

    $this->deleteJson(imUrl($b, "/{$id}"))->assertOk()->assertJsonPath('data.status', 'undone');
    expect(Entry::query()->where('book_id', $book->id)->count())->toBe(0)
        ->and($out)->toBeGreaterThan(0);
})->group('slow');

function imStatement(User $user, Business $b, Book $book, array $lines, string $wallet = 'EcoCash'): TestResponse
{
    Sanctum::actingAs($user);
    $csv = implode("\n", array_map(fn (array $r): string => implode(',', array_map(fn ($c): string => '"'.str_replace('"', '""', (string) $c).'"', $r)), $lines))."\n";

    return test()->postJson(imUrl($b), ['kind' => 'entries', 'book_id' => $book->ulid, 'source' => 'mobile_money', 'wallet' => $wallet, 'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)]);
}

it('reads an EcoCash statement: lines above the headings, balance-based direction, charges as their own entries', function () {
    [$user, $b, $book] = imOwner();
    $b->forceFill(['currency' => 'USD'])->save();

    $res = imStatement($user, $b, $book, [
        ['EcoCash Statement'], ['Account', '0771234567'], [],
        ['Date', 'Transaction ID', 'Type', 'Details', 'Amount', 'Fee', 'Balance'],
        ['05/12/2026 10:15', 'MP1001', 'Cash In', 'Deposit at agent', 'USD 100.00', '0.00', '100.00'],
        ['06/12/2026 09:00', 'MP1002', 'Send Money', 'To TARIRO MOYO 0771111111', '25.00', '0.50', '74.50'],
        ['07/12/2026 12:30', 'MP1003', 'Payment', 'OK STORE', '10.00', '0.00', '64.50'],
        ['08/12/2026 08:00', 'MP1004', 'Buy Airtime', 'Airtime 0772222222', '5.00', '0.00', '59.50'],
        ['13/12/2026 14:00', 'MP1005', 'Transfer', 'CHIPO', '40.00', '0.00', '99.50'],
        ['Total', '', '', '', '180.00'],
    ])->assertCreated()
        ->assertJsonPath('data.rows.total', 6)
        ->assertJsonPath('data.mapping.date', 'Date')
        ->assertJsonPath('data.mapping.type', 'Type')
        ->assertJsonPath('data.mapping.payment_mode', 'Payment mode');

    expect($res->json('data.headers'))->toBe(['Date', 'Type', 'Amount', 'Remarks', 'Category', 'Payment mode'])
        ->and($res->json('data.notes.0'))->toContain('Read 5 transactions')->toContain('1 charge added')
        ->and($res->json('data.notes.1'))->toContain('1 other line')
        ->and($res->json('data.sample.0'))->toBe(['2026-12-05', 'in', '100', 'Cash In: Deposit at agent (Ref MP1001)', '', 'EcoCash']);

    $id = $res->json('data.id');
    $this->putJson(imUrl($b, "/{$id}/mapping"), ['mapping' => $res->json('data.mapping'), 'options' => ['date_format' => 'Y-m-d', 'create_missing' => true]])->assertOk()->assertJsonPath('data.notes.0', fn ($v) => str_contains($v, 'Read 5'));
    $this->postJson(imUrl($b, "/{$id}/validate"))->assertStatus(202);
    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);

    // 100 + 40 in; 25 + 0.50 + 10 + 5 out.
    expect(imSummary($b, $book))->toMatchArray(['cash_in' => 14000, 'cash_out' => 4050, 'count' => 6]);
    expect(PaymentMode::query()->forBusiness($b)->where('name', 'EcoCash')->exists())->toBeTrue()
        ->and(Category::query()->forBusiness($b)->whereIn('name', ['Mobile money charges', 'Airtime'])->count())->toBe(2);

    // The same statement again adds nothing.
    $again = imStatement($user, $b, $book, [
        ['Date', 'Transaction ID', 'Type', 'Details', 'Amount', 'Fee', 'Balance'],
        ['05/12/2026 10:15', 'MP1001', 'Cash In', 'Deposit at agent', 'USD 100.00', '0.00', '100.00'],
    ])->assertCreated()->json('data.id');
    $this->putJson(imUrl($b, "/{$again}/mapping"), ['mapping' => ['date' => 'Date', 'type' => 'Type', 'amount' => 'Amount', 'remarks' => 'Remarks', 'category' => 'Category', 'payment_mode' => 'Payment mode'], 'options' => ['date_format' => 'Y-m-d', 'create_missing' => true, 'skip_duplicates' => true]])->assertOk();
    $this->postJson(imUrl($b, "/{$again}/validate"));
    $this->postJson(imUrl($b, "/{$again}/commit"));
    expect(imSummary($b, $book)['count'])->toBe(6);
});

it('leaves out other currencies and failed transactions, and lists rows it cannot place as problems', function () {
    [$user, $b, $book] = imOwner();
    $b->forceFill(['currency' => 'USD'])->save();

    $res = imStatement($user, $b, $book, [
        ['Date', 'Description', 'Debit', 'Credit', 'Currency', 'Status'],
        ['2026-12-05', 'Sale payment', '', '12.50', 'USD', 'Completed'],
        ['2026-12-06', 'Fuel', '8', '', 'USD', 'Completed'],
        ['2026-12-07', 'Local sale', '', '30', 'ZWG', 'Completed'],
        ['2026-12-08', 'Refund', '', '3', 'USD', 'Failed'],
        ['2026-12-09', 'Mystery', '', '', 'USD', 'Completed'],
    ])->assertCreated()->assertJsonPath('data.rows.total', 2);

    expect(implode(' ', $res->json('data.notes')))->toContain('1 row in ZWG left out')->toContain('1 transaction that did not complete');

    imStatement($user, $b, $book, [['Date', 'Description', 'Amount'], ['2026-12-05', 'Rent', '-5'], ['2026-12-06', 'Mystery', '5']])
        ->assertCreated()->assertJsonPath('data.notes.1', fn ($v) => str_contains($v, '1 could not be told apart'));

    imStatement($user, $b, $book, [['Name', 'Phone'], ['Tariro', '0771']])->assertUnprocessable()->assertJsonPath('code', 'statement_unrecognised');
});

it('says exactly why nothing could be imported, and lists the rows', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [['31.13.2026', 'in', '10', '', '', '', ''], ['99.99.2026', 'in', '20', '', '', '', ''], ['2026-01-05', 'in', 'abc', '', '', '', '']]);

    $data = $this->getJson(imUrl($b, "/{$id}"))->assertOk()->json('data');
    expect($data['status'])->toBe('failed')
        ->and($data['error'])->toContain('2 of the 3 rows have this problem: Date "31.13.2026"')->toContain('first on row 2')->toContain('date format')
        ->and($data['problem_kinds'][0]['rows'])->toBe(2)
        ->and($data['problems'])->toHaveCount(3)->and($data['problems'][2]['row'])->toBe(4)
        ->and($data['options'])->not->toHaveKey('problems');
});

it('refuses a file whose first row is data instead of column headings', function () {
    [$user, $b, $book] = imOwner();
    $file = UploadedFile::fake()->createWithContent('noheads.csv', "2026-01-05,in,150.00,Sales\n2026-01-06,out,20,Bread\n");

    imUpload($user, $b, $book, $file)->assertStatus(422)->assertJsonPath('code', 'import_no_headings')
        ->assertJsonPath('message', fn (string $m) => str_contains($m, '"2026-01-05"') && str_contains($m, 'column headings'));
    expect(ImportBatch::query()->count())->toBe(0);
});

it('detects dates written with a month name or a two-digit year, such as 1-Dec-26', function () {
    [$user, $b, $book] = imOwner();
    $id = imValidated($user, $b, $book, [
        ['1-Dec-26', 'in', '10', '', '', '', ''], ['02-Jan-26', 'in', '10', '', '', '', ''], ['1 December 2026', 'out', '5', '', '', '', ''],
        ['Dec 3, 2026', 'in', '10', '', '', '', ''], ['4/12/26', 'in', '10', '', '', '', ''], ['2026-12-05', 'in', '10', '', '', '', ''], ['31/12/2026', 'in', '10', '', '', '', ''],
    ], ['date_format' => 'auto']);

    $data = $this->getJson(imUrl($b, "/{$id}"))->assertOk()->json('data');
    expect($data['rows']['valid'])->toBe(7)->and($data['rows']['errors'])->toBe(0);

    $this->postJson(imUrl($b, "/{$id}/commit"))->assertStatus(202);
    expect(Entry::query()->where('book_id', $book->id)->orderBy('entry_at')->get()->map(fn ($e) => $e->entry_at->setTimezone($b->timezone)->format('Y-m-d'))->all())
        ->toBe(['2026-01-02', '2026-12-01', '2026-12-01', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-31']);
});
