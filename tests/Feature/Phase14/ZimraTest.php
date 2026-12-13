<?php

use App\Models\User;
use App\Models\ZimraDevice;
use App\Models\ZimraReceipt;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Zimra\ZimraService;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function zmSetup(): array
{
    test()->seed(BusinessTaxonomySeeder::class);
    Date::setTestNow('2026-12-10 09:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Zim '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Rufaro'])->assertCreated()->json('data.id');

    return [$api, $contact, $business];
}

function zmRegister(string $api, array $extra = []): void
{
    test()->putJson("{$api}/zimra", ['environment' => 'simulator', 'device_id' => 12345, 'serial_no' => 'SN001', 'activation_key' => 'ABCD1234'] + $extra)->assertOk();
    test()->postJson("{$api}/zimra/register")->assertOk()->assertJsonPath('data.device.registered', true);
}

function zmInvoice(string $api, string $contact, string $tax = '15', string $price = '100'): string
{
    return test()->postJson("{$api}/sales", [
        'kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'tax_rate' => $tax,
        'items' => [['description' => 'Consulting', 'quantity' => '2', 'unit_price' => $price], ['description' => 'Travel', 'quantity' => '1', 'unit_price' => '33.33']],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
}

it('registers a device, fiscalises invoices automatically, locks them, credits a cancelled one and closes the day', function () {
    [$api, $contact] = zmSetup();
    zmRegister($api);

    $this->getJson("{$api}/zimra")->assertOk()->assertJsonPath('data.device.taxpayer.tin', '1000000000')->assertJsonCount(3, 'data.device.taxes');
    $this->putJson("{$api}/zimra", ['mode' => 'auto'])->assertOk()->assertJsonPath('data.device.mode', 'auto');

    $first = zmInvoice($api, $contact);
    $second = zmInvoice($api, $contact);

    $show = $this->getJson("{$api}/sales/{$first}")->assertOk();
    expect($show->json('data.document.fiscal.status') ?? $show->json('data.fiscal.status'))->toBe('submitted');

    $zimra = $this->getJson("{$api}/zimra")->assertOk();
    expect($zimra->json('data.receipts'))->toHaveCount(2)
        ->and(collect($zimra->json('data.receipts'))->pluck('status')->unique()->all())->toBe(['submitted'])
        ->and($zimra->json('data.device.day.open'))->toBeTrue()
        ->and($zimra->json('data.device.day.receipts'))->toBe(2)
        ->and($zimra->json('data.device.last_error'))->toBeNull();

    $this->putJson("{$api}/sales/{$first}", ['contact_id' => $contact, 'issue_date' => '2026-12-10', 'items' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '1']]])
        ->assertStatus(422)->assertJsonPath('code', 'document_locked');

    $this->postJson("{$api}/sales/{$second}/status", ['status' => 'void'])->assertOk();
    $receipts = ZimraReceipt::query()->orderBy('receipt_global_no')->get();
    expect($receipts)->toHaveCount(3)
        ->and($receipts[2]->type)->toBe('credit_note')->and($receipts[2]->status)->toBe('submitted')->and($receipts[2]->total_minor)->toBeLessThan(0)
        ->and($receipts->pluck('receipt_counter')->all())->toBe([1, 2, 3]);

    $this->postJson("{$api}/zimra/close-day")->assertOk()->assertJsonPath('data.device.day.status', 'FiscalDayClosed')->assertJsonPath('data.device.last_error', null);

    zmInvoice($api, $contact, '0');
    $this->getJson("{$api}/zimra")->assertJsonPath('data.device.day.number', 2)->assertJsonPath('data.device.day.receipts', 1);
});

it('leaves invoices alone in manual mode until Fiscalise is pressed', function () {
    [$api, $contact] = zmSetup();
    zmRegister($api);
    $this->putJson("{$api}/zimra", ['mode' => 'manual'])->assertOk();

    $id = zmInvoice($api, $contact);
    expect(ZimraReceipt::query()->count())->toBe(0);

    $this->postJson("{$api}/sales/{$id}/fiscalise")->assertCreated();
    $this->postJson("{$api}/sales/{$id}/fiscalise")->assertStatus(422)->assertJsonPath('code', 'zimra_done');
    expect(ZimraReceipt::query()->first())->status->toBe('submitted')->verification_code->toHaveLength(16);
});

it('cannot be switched on before the device is registered', function () {
    [$api] = zmSetup();
    $this->putJson("{$api}/zimra", ['mode' => 'auto'])->assertStatus(422)->assertJsonPath('code', 'zimra_unregistered');
    $this->postJson("{$api}/zimra/register")->assertStatus(422)->assertJsonPath('code', 'zimra_missing');
});

it('refuses a tax rate that the device does not have, and still makes the invoice', function () {
    [$api, $contact] = zmSetup();
    zmRegister($api);
    $this->putJson("{$api}/zimra", ['mode' => 'auto'])->assertOk();

    zmInvoice($api, $contact, '7.5');

    expect(ZimraReceipt::query()->count())->toBe(0)
        ->and(ZimraDevice::query()->first()->last_error)->toContain('7.5');
});

it('keeps a receipt that could not be sent, and sends it later in order', function () {
    [$api, $contact, $business] = zmSetup();
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $pem);
    $device = app(ZimraService::class)->device($business);
    $device->forceFill(['environment' => 'test', 'device_id' => 777, 'serial_no' => 'X', 'status' => 'registered', 'certificate' => 'CERT', 'private_key' => $pem, 'mode' => 'auto', 'qr_url' => 'https://fdmstest.zimra.co.zw'])->save();

    Http::fake([
        '*/GetConfig' => Http::response(['taxPayerName' => 'T', 'taxPayerTIN' => '1', 'applicableTaxes' => [['taxID' => 3, 'taxName' => '15%', 'taxPercent' => 15]], 'qrUrl' => 'https://fdmstest.zimra.co.zw', 'certificateValidTill' => '2027-12-01T00:00:00']),
        '*/GetStatus' => Http::response(['fiscalDayStatus' => 'FiscalDayClosed']),
        '*/OpenDay' => Http::response(['fiscalDayNo' => 4]),
        '*/SubmitReceipt' => Http::sequence()->push(['title' => 'down'], 503)->push(['receiptID' => 55, 'validationErrors' => null]),
    ]);

    $id = zmInvoice($api, $contact);
    $receipt = ZimraReceipt::query()->firstOrFail();
    expect($receipt->status)->toBe('pending')->and($receipt->fiscal_day_no)->toBe(4)->and($receipt->last_error)->toContain('down');

    $this->getJson("{$api}/sales/{$id}")->assertOk();
    app(ZimraService::class)->maintain($device->fresh());

    expect($receipt->fresh())->status->toBe('submitted')->fdms_receipt_id->toBe(55);
});
