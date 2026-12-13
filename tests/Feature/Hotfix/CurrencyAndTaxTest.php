<?php

use App\Models\Book;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\ZimraReceipt;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\LedgerSummaryService;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** A business with one customer; returns [api, contact, business]. */
function hxBusiness(): array
{
    test()->seed(BusinessTaxonomySeeder::class);
    Date::setTestNow('2026-12-10 09:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Hotfix '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Rufaro'])->assertCreated()->json('data.id');

    return [$api, $contact, $business];
}

function hxRegister(string $api): void
{
    test()->putJson("{$api}/zimra", ['environment' => 'simulator', 'device_id' => 12345, 'serial_no' => 'SN001', 'activation_key' => 'ABCD1234'])->assertOk();
    test()->postJson("{$api}/zimra/register")->assertOk();
}

/** A business that also works in ZiG, with a ZiG cashbook; returns [api, contact, business, usdBook, zwgBook]. */
function hxSetup(): array
{
    [$api, $contact, $business] = hxBusiness();
    test()->patchJson($api, ['extra_currencies' => ['ZWG']])->assertOk();
    $zwg = test()->postJson("{$api}/books", ['name' => 'ZiG till', 'currency' => 'ZWG'])->assertCreated()->json('data.id');
    $usd = Book::query()->where('business_id', $business->id)->where('currency', 'USD')->value('ulid');

    return [$api, $contact, $business, $usd, $zwg];
}

function hxEntry(string $api, string $book, string $type, string $amount): void
{
    test()->postJson("{$api}/books/{$book}/entries", ['type' => $type, 'amount' => $amount], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
}

function hxCodes(string $api): array
{
    return collect(test()->getJson("{$api}/tax-codes")->assertOk()->json('data'))->keyBy('code')->map(fn ($c) => $c['id'])->all();
}

it('seeds Standard, Zero-rated and Exempt tax codes for a new business', function () {
    [$api] = hxBusiness();
    $codes = collect($this->getJson("{$api}/tax-codes")->assertOk()->json('data'))->keyBy('code');

    expect($codes->keys()->sort()->values()->all())->toBe(['EXEMPT', 'STD', 'ZERO'])
        ->and($codes['STD']['rate_bps'])->toBe(1550)->and($codes['ZERO']['kind'])->toBe('zero_rated')->and($codes['EXEMPT']['kind'])->toBe('exempt');
});

it('sums money per currency and never adds USD and ZiG together', function () {
    [$api, , $business, $usd, $zwg] = hxSetup();
    hxEntry($api, $usd, 'in', '100');
    hxEntry($api, $zwg, 'in', '2500');
    hxEntry($api, $zwg, 'out', '500');

    $rows = LedgerSummaryService::sumByCurrency(Entry::query()->where('entries.business_id', $business->id), 'USD');
    expect(collect($rows)->pluck('currency')->all())->toBe(['USD', 'ZWG'])
        ->and($rows[1]['cash_in'])->toBe(250000)->and($rows[1]['net'])->toBe(200000)->and($rows[0]['net'])->toBe(10000);

    // Each cashbook reports in its own currency.
    $this->getJson("{$api}/books/{$zwg}/entries/summary")->assertOk()->assertJsonPath('data.currency', 'ZWG')->assertJsonPath('data.net', 200000);
    $this->getJson("{$api}/books")->assertOk()->assertJsonFragment(['currency' => 'ZWG']);

    // A report over every cashbook shows one currency at a time and lists the others.
    $r = $this->getJson("{$api}/reports/preview?".http_build_query(['type' => 'category_wise']))->assertOk()->json('data.meta');
    expect($r['currency'])->toBe('USD')->and($r['currencies'])->toBe(['USD', 'ZWG']);
    $this->getJson("{$api}/reports/preview?".http_build_query(['type' => 'category_wise', 'currency' => 'ZWG']))->assertOk()->assertJsonPath('data.meta.currency', 'ZWG');

    // An entry with no account goes to a ZiG cash account made for it.
    expect(MoneyAccount::query()->where('business_id', $business->id)->where('currency', 'ZWG')->value('name'))->toBe('Cash ZWG');
});

it('works out tax per invoice line, exclusive and inclusive, and keeps legacy invoices as they were', function () {
    [$api, $contact] = hxBusiness();
    $c = hxCodes($api);

    // Exclusive: 100 at 15.5% + 50 exempt.
    $doc = $this->postJson("{$api}/sales", [
        'kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10',
        'items' => [['description' => 'Bread', 'quantity' => '1', 'unit_price' => '100', 'tax_code_id' => $c['STD']], ['description' => 'Rent', 'quantity' => '1', 'unit_price' => '50', 'tax_code_id' => $c['EXEMPT']]],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data');
    expect($doc['subtotal']['amount_minor'])->toBe(15000)->and($doc['tax']['amount_minor'])->toBe(1550)->and($doc['total']['amount_minor'])->toBe(16550)
        ->and($doc['line_tax'])->toBeTrue()->and($doc['tax_breakdown'])->toHaveCount(2);

    // Inclusive: 115.50 with 15.5% inside it is 100 + 15.50.
    $inc = $this->postJson("{$api}/sales", [
        'kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'prices_include_tax' => true,
        'items' => [['description' => 'Bread', 'quantity' => '1', 'unit_price' => '115.50', 'tax_code_id' => $c['STD']]],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data');
    expect($inc['subtotal']['amount_minor'])->toBe(10000)->and($inc['tax']['amount_minor'])->toBe(1550)->and($inc['total']['amount_minor'])->toBe(11550)->and($inc['prices_include_tax'])->toBeTrue();

    // A single "Tax %" invoice reads exactly as before.
    $old = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'tax_rate' => '15', 'items' => [['description' => 'Consulting', 'quantity' => '2', 'unit_price' => '100']]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data');
    expect($old['line_tax'])->toBeFalse()->and($old['tax_rate'])->toBe('15')->and($old['tax']['amount_minor'])->toBe(3000);

    // An unknown code is refused.
    $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'items' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '1', 'tax_code_id' => 'nope']]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
});

it('keeps an invoice in its own currency and only pays it into a cashbook in that currency', function () {
    [$api, $contact, , $usd, $zwg] = hxSetup();
    $doc = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'currency' => 'ZWG', 'items' => [['description' => 'Maize', 'quantity' => '2', 'unit_price' => '500']]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.currency', 'ZWG')->json('data.id');

    $this->postJson("{$api}/sales/{$doc}/payments", ['amount' => '400', 'book_id' => $usd], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422)->assertJsonPath('code', 'currency_mismatch');
    $this->postJson("{$api}/sales/{$doc}/payments", ['amount' => '400', 'book_id' => $zwg], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $this->getJson("{$api}/books/{$zwg}/entries/summary")->assertJsonPath('data.cash_in', 40000);

    // The next invoice for this customer starts in ZiG; the list totals stay per currency.
    $next = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'items' => [['description' => 'Maize', 'quantity' => '1', 'unit_price' => '10']]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    expect($next->json('data.currency'))->toBe('ZWG');
    $list = $this->getJson("{$api}/sales")->assertOk()->json('data');
    expect(collect($list['totals_by_currency'])->firstWhere('currency', 'ZWG')['unpaid']['amount_minor'])->toBe(61000)
        ->and($list['totals']['unpaid']['currency'])->toBe('USD')->and($list['totals']['unpaid']['amount_minor'])->toBe(0);
});

it('keeps Who Owes Me per currency', function () {
    [$api, $contact] = hxSetup();
    $this->postJson("{$api}/credit/{$contact}", ['side' => 'receivable', 'kind' => 'charge', 'amount' => '100'])->assertCreated();
    $this->postJson("{$api}/credit/{$contact}", ['side' => 'receivable', 'kind' => 'charge', 'amount' => '8500', 'currency' => 'ZWG'])->assertCreated();
    $this->postJson("{$api}/credit/{$contact}", ['side' => 'receivable', 'kind' => 'charge', 'amount' => '1', 'currency' => 'EUR'])->assertUnprocessable();

    $data = $this->getJson("{$api}/credit")->assertOk()->json('data');
    $by = collect($data['totals_by_currency']['receivable'])->keyBy('currency');
    expect($by['USD']['outstanding']['amount_minor'])->toBe(10000)->and($by['ZWG']['outstanding']['amount_minor'])->toBe(850000)
        ->and($data['totals']['receivable']['outstanding']['amount_minor'])->toBe(10000)
        ->and(collect($data['people'])->pluck('currency')->sort()->values()->all())->toBe(['USD', 'ZWG']);
});

it('fiscalises in the invoice currency with tax per line, and credits in the same currency and lines', function () {
    [$api, $contact, , , $zwg] = hxSetup();
    hxRegister($api);
    $this->putJson("{$api}/zimra", ['mode' => 'auto'])->assertOk();
    // The device's taxes: 1 exempt, 2 zero, 3 standard 15%. Map the codes to them.
    $c = hxCodes($api);
    $this->patchJson("{$api}/tax-codes/{$c['STD']}", ['rate_bps' => 1500, 'zimra_tax_id' => 3])->assertOk();

    $usd = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'currency' => 'USD',
        'items' => [['description' => 'Bread', 'quantity' => '1', 'unit_price' => '100', 'tax_code_id' => $c['STD']], ['description' => 'Rent', 'quantity' => '1', 'unit_price' => '50', 'tax_code_id' => $c['EXEMPT']], ['description' => 'Milk', 'quantity' => '1', 'unit_price' => '20', 'tax_code_id' => $c['ZERO']]]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    $zig = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'currency' => 'ZWG',
        'items' => [['description' => 'Bread', 'quantity' => '1', 'unit_price' => '2000', 'tax_code_id' => $c['STD']]]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

    $receipts = ZimraReceipt::query()->orderBy('id')->get();
    expect($receipts)->toHaveCount(2)->and($receipts->pluck('status')->unique()->all())->toBe(['submitted'])
        ->and($receipts[0]->currency)->toBe('USD')->and($receipts[1]->currency)->toBe('ZWG')
        ->and(collect($receipts[0]->payload['receiptTaxes'])->pluck('taxID')->sort()->values()->all())->toBe([1, 2, 3])
        ->and(collect($receipts[0]->payload['receiptTaxes'])->firstWhere('taxID', 3)['taxAmount'])->toEqual(15)
        ->and($receipts[1]->payload['receiptCurrency'])->toBe('ZWG');

    // Cancelling the ZiG invoice credits it in ZiG, line for line.
    $this->postJson("{$api}/sales/{$zig}/status", ['status' => 'void'])->assertOk();
    $credit = ZimraReceipt::query()->where('type', 'credit_note')->firstOrFail();
    expect($credit->currency)->toBe('ZWG')->and($credit->total_minor)->toBe(-$receipts[1]->total_minor)
        ->and(count($credit->payload['receiptLines']))->toBe(count($receipts[1]->payload['receiptLines']))
        ->and($credit->payload['receiptLines'][0]['receiptLineTotal'])->toBeLessThan(0);
    expect($usd)->not->toBeEmpty();
});

it('refuses to fiscalise a currency the device may not use', function () {
    [$api, $contact] = hxBusiness();
    $this->patchJson($api, ['extra_currencies' => ['ZAR']])->assertOk();
    hxRegister($api);
    $this->putJson("{$api}/zimra", ['mode' => 'manual'])->assertOk();
    $id = $this->postJson("{$api}/sales", ['kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'currency' => 'ZAR', 'items' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '10']]],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

    $this->postJson("{$api}/sales/{$id}/fiscalise")->assertStatus(422)->assertJsonPath('code', 'zimra_currency');
});
