<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\Reconciliation;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Reconciliation\MatchEngine;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
});

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p9rLedger(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p9rEntry(User $u, Business $b, Book $book, string $type, string $amount, string $date, string $remarks = ''): Entry
{
    return app(EntryService::class)->create($b, $u, $book, ['type' => $type, 'amount' => $amount, 'entry_at' => $date.' 10:00:00', 'remarks' => $remarks]);
}

function p9rBase(Business $b): string
{
    return "/api/v1/businesses/{$b->ulid}";
}

/** Statement with the given lines [date, description, amount, reference?]. */
function p9rStatement(Business $b, MoneyAccount $a, string $closing, array $lines): array
{
    return test()->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'opening_balance' => '0', 'closing_balance' => $closing,
        'lines' => array_map(fn (array $l): array => ['date' => $l[0], 'description' => $l[1], 'amount' => $l[2], 'reference' => $l[3] ?? null], $lines),
    ])->assertCreated()->json('data');
}

function p9rStart(Business $b, string $statementId): string
{
    return test()->postJson(p9rBase($b).'/reconciliations', ['statement_id' => $statementId])->assertCreated()->json('data.id');
}

it('imports a statement, skipping lines that were already imported', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    $lines = [['2026-03-05', 'Deposit', '100.00'], ['2026-03-06', 'Fee', '-2.50'], ['2026-03-06', 'Fee', '-2.50']];

    $first = p9rStatement($b, $a, '95.00', $lines);
    expect($first['imported'])->toBe(3)->and($first['duplicates'])->toBe(0)->and($first['lines_count'])->toBe(3);

    $again = p9rStatement($b, $a, '95.00', $lines);
    expect($again['imported'])->toBe(0)->and($again['duplicates'])->toBe(3);
});

it('reads a CSV with separate debit and credit columns and d/m/Y dates', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    $csv = "Date,Narrative,Debit,Credit,Balance\n05/03/2026,Salary in,,\"1,000.00\",\"1,000.00\"\n07/03/2026,Shop,25.50,,974.50\n";

    $res = $this->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'closing_balance' => '974.50', 'date_format' => 'd/m/Y',
        'file' => UploadedFile::fake()->createWithContent('stmt.csv', $csv),
    ])->assertCreated()->assertJsonPath('data.source', 'upload');

    $show = $this->getJson(p9rBase($b).'/statements/'.$res->json('data.id'))->assertOk();
    expect($show->json('data.lines.0.amount.minor'))->toBe(100000)->and($show->json('data.lines.1.amount.minor'))->toBe(-2550)->and($show->json('data.lines.1.date'))->toBe('2026-03-07');
});

it('works out the date format by itself, including times and day-first dates', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    $csv = 'Date,Description,Amount
01/11/2026 14:22:10,Shop,-10.00
3/11/2026,Airtime,-5.00
2026-11-04T09:15:00,Sales,40.00
05 Nov 2026,Fee,-1.00
20261106,Rent,-2.00
';

    $res = $this->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'closing_balance' => '22.00',
        'file' => UploadedFile::fake()->createWithContent('stmt.csv', $csv),
    ])->assertCreated();

    $dates = collect($this->getJson(p9rBase($b).'/statements/'.$res->json('data.id'))->assertOk()->json('data.lines'))->pluck('date')->sort()->values()->all();
    expect($dates)->toBe(['2026-11-01', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06']);
});

it('reads short bank dates like 12-Aug-26 and decides day or month first from the whole column', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    $read = function (string $csv) use ($b, $a): array {
        $res = $this->postJson(p9rBase($b).'/statements', [
            'account_id' => $a->ulid, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'closing_balance' => '0',
            'file' => UploadedFile::fake()->createWithContent('stmt.csv', "Date,Description,Amount\n".$csv),
        ])->assertCreated();

        return collect($this->getJson(p9rBase($b).'/statements/'.$res->json('data.id'))->assertOk()->json('data.lines'))->pluck('date')->sort()->values()->all();
    };

    expect($read("12-Aug-26,Shop,-10.00\n3-Sep-26,Fee,-1.00\n\"Tue, 15 Sept 2026\",Rent,-2.00\n"))->toBe(['2026-08-12', '2026-09-03', '2026-09-15'])
        // 03/04 is the 3rd of April when another line (13/04) shows the column is day first
        ->and($read("03/04/2026,A,-1.00\n13/04/2026,B,-1.00\n"))->toBe(['2026-04-03', '2026-04-13'])
        // and the 4th of March when another line (04/13) shows it is month first
        ->and($read("03/04/2026,C,-3.00\n04/13/2026,D,-4.00\n"))->toBe(['2026-03-04', '2026-04-13'])
        ->and($read("\"Aug 12, 2026\",E,-5.00\n"))->toBe(['2026-08-12']);
});

it('reads a statement printed page by page, skipping the summary between pages, and treats a negative debit as money back', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    // Made-up lines in the layout of a real bank export: debit and credit columns, "Sept", and between the pages
    // the account number (turned into 1.23E+12 by Excel), the opening and closing balance, and the headings again.
    $csv = 'Date,Description,Value Date,Reference Number,DEBIT,CREDIT,Balance
31-Aug-26,ACCOUNT FEES,1-Sept-26,REF001,5.5,,94.5
1-Sept-26,CASH DEPOSIT,1-Sept-26,REF002,,200,294.5
1.23E+12,ACCOUNT HOLDER,,,,,
Opening Balance,USD 100.00,,,,,
Closing Balance,USD 294.50,,,,,
Date,Description,Value Date,Reference Number,DEBIT,CREDIT,Balance
5-Sept-26,TRANSFER OUT,5-Sept-26,REF003,103,,191.5
5-Sept-26,TRANSFER OUT REVERSED,5-Sept-26,REF003,-103,,294.5
';

    $res = $this->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-08-01', 'period_end' => '2026-09-30', 'closing_balance' => '294.50',
        'file' => UploadedFile::fake()->createWithContent('stmt.csv', $csv),
    ])->assertCreated();

    $lines = collect($this->getJson(p9rBase($b).'/statements/'.$res->json('data.id'))->assertOk()->json('data.lines'))
        ->sortBy(fn ($l) => $l['reference'].$l['description'])->values();
    expect($lines)->toHaveCount(4)
        ->and($lines->map(fn ($l) => [$l['date'], $l['amount']['minor']])->all())->toBe([
            ['2026-08-31', -550], ['2026-09-01', 20000], ['2026-09-05', -10300], ['2026-09-05', 10300],
        ]);

    // a file with no amounts at all says so
    $this->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-08-01', 'period_end' => '2026-09-30', 'closing_balance' => '0',
        'file' => UploadedFile::fake()->createWithContent('empty.csv', "Date,Description,DEBIT,CREDIT\nOpening Balance,USD 1.00,,\n"),
    ])->assertUnprocessable()->assertJsonPath('code', 'statement_empty');
});

it('says plainly when a statement date cannot be read', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);

    $this->postJson(p9rBase($b).'/statements', [
        'account_id' => $a->ulid, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'closing_balance' => '0',
        'file' => UploadedFile::fake()->createWithContent('stmt.csv', 'Date,Description,Amount
last tuesday,Shop,-10.00
'),
    ])->assertUnprocessable()->assertJsonPath('code', 'statement_date');
});

it('matches, confirms, completes, locks entries and reopens', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    $inv = p9rEntry($u, $b, $book, 'in', '100', '2026-03-10', 'Invoice INV-1001 Chipo');
    $pos = p9rEntry($u, $b, $book, 'out', '40', '2026-03-12', 'Stationery');
    $s = p9rStatement($b, $a, '57.50', [['2026-03-11', 'TRANSFER FROM CHIPO', '100.00', 'INV-1001'], ['2026-03-12', 'POS STATIONERY', '-40.00'], ['2026-03-31', 'BANK FEE', '-2.50']]);
    $rec = p9rStart($b, $s['id']);
    $url = p9rBase($b)."/reconciliations/{$rec}";

    $this->postJson("{$url}/auto-match", ['auto_confirm' => true])->assertOk()->assertJsonPath('data.confirmed', 1)->assertJsonPath('data.suggested', 1);

    $view = $this->getJson($url)->assertOk();
    $lines = collect($view->json('data.lines'))->keyBy('description');
    expect($lines['TRANSFER FROM CHIPO']['status'])->toBe('matched')->and($lines['POS STATIONERY']['status'])->toBe('suggested')->and($lines['BANK FEE']['status'])->toBe('unmatched');

    $this->postJson("{$url}/complete")->assertUnprocessable()->assertJsonPath('code', 'unresolved_lines');

    $matchId = $lines['POS STATIONERY']['matches'][0]['id'];
    $this->postJson("{$url}/matches/{$matchId}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
    $this->postJson("{$url}/create-entry-from-line", ['line_id' => $lines['BANK FEE']['id'], 'book_id' => $book->ulid, 'remarks' => 'Bank fee'])->assertCreated();

    $variance = $this->getJson("{$url}/variance")->assertOk();
    expect($variance->json('data.variance.minor'))->toBe(0)->and($variance->json('data.can_complete'))->toBeTrue()->and($variance->json('data.cleared_balance.minor'))->toBe(5750);

    $this->postJson("{$url}/complete")->assertOk()->assertJsonPath('data.status', 'completed');

    // reconciled entries are locked
    $entryUrl = p9rBase($b)."/books/{$book->ulid}/entries/{$inv->ulid}";
    $this->patchJson($entryUrl, ['remarks' => 'changed', 'version' => 1])->assertUnprocessable()->assertJsonPath('code', 'entry_reconciled');
    $this->deleteJson($entryUrl)->assertUnprocessable()->assertJsonPath('code', 'entry_reconciled');
    $this->postJson("{$url}/auto-match")->assertUnprocessable()->assertJsonPath('code', 'reconciliation_closed');

    $this->postJson("{$url}/reopen")->assertOk()->assertJsonPath('data.status', 'reopened');
    $this->patchJson($entryUrl, ['remarks' => 'changed', 'version' => 1])->assertOk();
    expect(Entry::query()->whereNotNull('reconciliation_id')->count())->toBe(0);
});

it('needs an adjustment entry to complete with a variance', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    p9rEntry($u, $b, $book, 'in', '100', '2026-03-10');
    $s = p9rStatement($b, $a, '101.20', [['2026-03-10', 'Deposit', '100.00'], ['2026-03-31', 'Interest', '1.20']]);
    $rec = p9rStart($b, $s['id']);
    $url = p9rBase($b)."/reconciliations/{$rec}";
    $this->postJson("{$url}/auto-match", ['auto_confirm' => true])->assertOk();
    $lines = collect($this->getJson($url)->json('data.lines'))->keyBy('description');
    $this->postJson("{$url}/matches/{$lines['Deposit']['matches'][0]['id']}/confirm")->assertOk();
    $this->postJson("{$url}/lines/{$lines['Interest']['id']}/ignore")->assertOk()->assertJsonPath('data.status', 'ignored');

    $this->postJson("{$url}/complete")->assertUnprocessable()->assertJsonPath('code', 'variance_not_zero');
    $this->postJson("{$url}/complete", ['adjustment' => ['book_id' => $book->ulid, 'remarks' => 'Interest']])->assertOk()->assertJsonPath('data.status', 'completed');

    $adjustment = Entry::query()->forBusiness($b)->where('source', 'statement')->firstOrFail();
    expect($adjustment->amount_minor)->toBe(120)->and($adjustment->reconciliation_id)->not->toBeNull();
});

it('matches one deposit to several entries and one entry to several part payments', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    p9rEntry($u, $b, $book, 'in', '60', '2026-03-10', 'Sale one');
    p9rEntry($u, $b, $book, 'in', '40', '2026-03-10', 'Sale two');
    p9rEntry($u, $b, $book, 'in', '90', '2026-03-20', 'Invoice 77');
    $s = p9rStatement($b, $a, '190.00', [['2026-03-11', 'CASH DEPOSIT', '100.00'], ['2026-03-21', 'PART 1', '50.00'], ['2026-03-22', 'PART 2', '40.00']]);
    $rec = p9rStart($b, $s['id']);
    $url = p9rBase($b)."/reconciliations/{$rec}";

    $this->postJson("{$url}/auto-match")->assertOk()->assertJsonPath('data.suggested', 4);
    $view = collect($this->getJson($url)->json('data.lines'))->keyBy('description');

    expect($view['CASH DEPOSIT']['matches'])->toHaveCount(2)->and(collect($view['CASH DEPOSIT']['matches'])->pluck('method')->unique()->all())->toBe(['combo'])
        ->and($view['PART 1']['matches'])->toHaveCount(1);

    foreach ($view as $line) {
        foreach ($line['matches'] as $m) {
            $this->postJson("{$url}/matches/{$m['id']}/confirm")->assertOk();
        }
    }

    $this->postJson("{$url}/complete")->assertOk();
});

it('rejects impossible manual matches', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    $in = p9rEntry($u, $b, $book, 'in', '100', '2026-03-10');
    $out = p9rEntry($u, $b, $book, 'out', '30', '2026-03-10');
    $s = p9rStatement($b, $a, '70.00', [['2026-03-10', 'Deposit', '100.00'], ['2026-03-10', 'Debit', '-30.00']]);
    $rec = p9rStart($b, $s['id']);
    $url = p9rBase($b)."/reconciliations/{$rec}";
    $lines = collect($this->getJson($url)->json('data.lines'))->keyBy('description');

    $this->postJson("{$url}/matches", ['line_id' => $lines['Deposit']['id'], 'entry_id' => $out->ulid])->assertUnprocessable()->assertJsonPath('code', 'match_direction');
    $this->postJson("{$url}/matches", ['line_id' => $lines['Deposit']['id'], 'entry_id' => $in->ulid, 'amount' => '150'])->assertUnprocessable()->assertJsonPath('code', 'match_allocation');
    $this->postJson("{$url}/matches", ['line_id' => $lines['Deposit']['id'], 'entry_id' => $in->ulid, 'amount' => '60'])->assertCreated();
    $this->postJson("{$url}/matches", ['line_id' => $lines['Deposit']['id'], 'entry_id' => $in->ulid, 'amount' => '60'])->assertUnprocessable();

    $entry = $this->getJson($url)->json('data.unreconciled_entries');
    expect(collect($entry)->firstWhere('id', $in->ulid)['cleared'])->toBeFalse(); // only 60 of 100 is allocated
});

it('refuses members without the reconcile capability, and other tenants', function () {
    [$u, $b, $book, $a] = p9rLedger();
    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'data_operator', 'can_view_totals' => true]);
    $accountant = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $accountant->id, 'role' => BusinessRole::from(BusinessRole::ACCOUNTANT), 'status' => MemberStatus::Active, 'joined_at' => now()]);

    Sanctum::actingAs($employee);
    $this->getJson(p9rBase($b).'/statements')->assertForbidden();

    [$other] = p9rLedger();
    Sanctum::actingAs($other);
    $this->getJson(p9rBase($b).'/statements')->assertNotFound();

    Sanctum::actingAs($accountant);
    $this->getJson(p9rBase($b).'/statements')->assertOk();
});

it('does not let one business reach another business\'s reconciliation', function () {
    [$u, $b, , $a] = p9rLedger();
    Sanctum::actingAs($u);
    $s = p9rStatement($b, $a, '0', [['2026-03-05', 'Deposit', '5.00']]);
    $rec = p9rStart($b, $s['id']);

    [$other, $ob] = p9rLedger();
    Sanctum::actingAs($other);
    $this->getJson(p9rBase($ob)."/reconciliations/{$rec}")->assertNotFound();
    $this->getJson(p9rBase($ob)."/statements/{$s['id']}")->assertNotFound();
});

it('matches a labelled fixture set with at least 95 percent precision and good recall', function () {
    $lines = [];
    $entries = [];
    $truth = [];
    mt_srand(7);
    $names = ['Chipo Traders', 'Mutare Hardware', 'City Fuel', 'Sunrise Bakery', 'Zuva Stationers', 'Kudzai Transport', 'Tendai Foods', 'Moyo Electrical'];

    for ($i = 1; $i <= 60; $i++) {
        $amount = (mt_rand(1, 400) * 100 + [0, 25, 50, 75][mt_rand(0, 3)]) * (mt_rand(0, 1) ? 1 : -1);
        $day = mt_rand(1, 25);
        $name = $names[$i % count($names)];
        $entries[] = ['id' => $i, 'date' => sprintf('2026-03-%02d', $day), 'amount' => $amount, 'text' => "Payment {$name} inv {$i}"];
        $lines[] = ['id' => 1000 + $i, 'date' => sprintf('2026-03-%02d', min(28, $day + mt_rand(0, 2))), 'amount' => $amount, 'text' => strtoupper($name).' REF'.$i, 'ref' => (string) $i];
        $truth[1000 + $i] = $i;
    }

    // noise on both sides that should stay unmatched
    for ($i = 1; $i <= 15; $i++) {
        $entries[] = ['id' => 500 + $i, 'date' => '2026-03-27', 'amount' => 7777700 + $i * 1000, 'text' => 'Unrelated '.$i];
        $lines[] = ['id' => 2000 + $i, 'date' => '2026-03-03', 'amount' => -8888800 - $i * 1000, 'text' => 'Mystery '.$i, 'ref' => null];
    }

    $found = (new MatchEngine)->suggest($lines, $entries);
    $good = 0;
    $judged = 0;

    foreach ($found as $m) {
        if (! in_array($m['method'], ['exact', 'fuzzy'], true)) {
            continue;
        }

        $judged++;
        $good += ($truth[$m['line_id']] ?? null) === $m['allocations'][0]['entry_id'] ? 1 : 0;
    }

    expect($judged)->toBeGreaterThan(0)->and($good / $judged)->toBeGreaterThanOrEqual(0.95)->and($good / 60)->toBeGreaterThanOrEqual(0.9);
    expect(collect($found)->pluck('line_id')->filter(fn ($id) => $id >= 2000)->all())->toBe([]);
});

it('bounds the combination search', function () {
    $entries = [];

    for ($i = 1; $i <= 60; $i++) {
        $entries[] = ['id' => $i, 'date' => '2026-03-10', 'amount' => 1000 + $i * 7, 'text' => ''];
    }

    $started = microtime(true);
    (new MatchEngine)->suggest([['id' => 1, 'date' => '2026-03-10', 'amount' => 999999, 'text' => '', 'ref' => null]], $entries);

    expect(microtime(true) - $started)->toBeLessThan(2.0);
});

it('cancels matching that was started, keeps the statement, and deletes it with its matching', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    p9rEntry($u, $b, $book, 'in', '100', '2026-03-10', 'Invoice INV-1001 Chipo');
    $s = p9rStatement($b, $a, '100.00', [['2026-03-11', 'TRANSFER FROM CHIPO', '100.00', 'INV-1001']]);
    $rec = p9rStart($b, $s['id']);
    $this->postJson(p9rBase($b)."/reconciliations/{$rec}/auto-match", ['auto_confirm' => true])->assertOk();

    $this->getJson(p9rBase($b).'/reconciliations')->assertOk()->assertJsonPath('data.0.progress.total', 1)->assertJsonPath('data.0.progress.handled', 1);

    // Cancel: the matching goes, the statement stays and can be started again.
    $this->deleteJson(p9rBase($b)."/reconciliations/{$rec}")->assertOk();
    $this->getJson(p9rBase($b)."/reconciliations/{$rec}")->assertNotFound();
    $this->getJson(p9rBase($b)."/statements/{$s['id']}")->assertOk();
    $rec2 = p9rStart($b, $s['id']);

    // Delete the statement while matching is still open: both go.
    $this->deleteJson(p9rBase($b)."/statements/{$s['id']}")->assertOk();
    $this->getJson(p9rBase($b)."/reconciliations/{$rec2}")->assertNotFound();

    // A finished reconciliation is protected.
    $s2 = p9rStatement($b, $a, '5.00', [['2026-03-05', 'GIFT', '5.00']]);
    $rec3 = p9rStart($b, $s2['id']);
    Reconciliation::query()->where('ulid', $rec3)->update(['status' => 'completed']);
    $this->deleteJson(p9rBase($b)."/reconciliations/{$rec3}")->assertStatus(422);
    $this->deleteJson(p9rBase($b)."/statements/{$s2['id']}")->assertStatus(422);
});

it('explains what a statement is compared with, and lets the account be changed before matching', function () {
    [$u, $b, $book, $a] = p9rLedger();
    Sanctum::actingAs($u);
    $bank = MoneyAccount::query()->create(['business_id' => $b->id, 'name' => 'Bank', 'kind' => 'bank', 'currency' => $a->currency, 'opening_balance_minor' => 0, 'cached_balance_minor' => 0, 'is_default' => false]);
    p9rEntry($u, $b, $book, 'in', '100', '2026-03-10', 'Invoice INV-1001 Chipo'); // recorded to the default account
    $s = p9rStatement($b, $bank, '100.00', [['2026-03-11', 'TRANSFER FROM CHIPO', '100.00', 'INV-1001']]);
    $rec = p9rStart($b, $s['id']);
    $url = p9rBase($b)."/reconciliations/{$rec}";

    $this->getJson(p9rBase($b).'/statements/coverage?from=2026-03-01&to=2026-03-31')->assertOk()
        ->assertJsonPath('data.0.entries', 1)->assertJsonPath('data.1.name', 'Bank')->assertJsonPath('data.1.entries', 0);

    $view = $this->getJson($url)->assertOk()->assertJsonPath('data.comparison.account', 'Bank')->assertJsonPath('data.comparison.entries', 0);
    $others = $view->json('data.comparison.other_accounts');
    expect($others)->toHaveCount(1)->and($others[0]['count'])->toBe(1);

    $this->postJson("{$url}/account", ['account_id' => $others[0]['id']])->assertOk()->assertJsonPath('data.comparison.entries', 1);
    $this->postJson("{$url}/auto-match", ['auto_confirm' => true])->assertOk()->assertJsonPath('data.confirmed', 1);
    $this->postJson("{$url}/account", ['account_id' => $bank->ulid])->assertStatus(422); // matches exist now
});
