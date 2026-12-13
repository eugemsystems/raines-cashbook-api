<?php

use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function isSetup(): array
{
    Date::setTestNow('2026-12-10 09:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'InvStock '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Rufaro'])->assertCreated()->json('data.id');
    $product = test()->postJson("{$api}/products", ['name' => 'Door frame', 'price' => '40', 'opening_qty' => '10', 'opening_cost' => '25'])->assertCreated()->json('data.id');

    return [$api, $contact, $product];
}

function isInvoice(string $api, string $contact, string $product, string $qty, string $kind = 'invoice')
{
    return test()->postJson("{$api}/sales", [
        'kind' => $kind, 'contact_id' => $contact, 'issue_date' => '2026-12-10',
        'items' => [['description' => 'Door frame', 'quantity' => $qty, 'unit_price' => '40', 'product_id' => $product], ['description' => 'Delivery', 'quantity' => '1', 'unit_price' => '5']],
    ], ['Idempotency-Key' => (string) Str::uuid()]);
}

function isOnHand(string $api, string $product): string
{
    return test()->getJson("{$api}/products/{$product}")->assertOk()->json('data.on_hand');
}

it('takes stock off the shelf when an invoice names a product, and keeps it in step with edits', function () {
    [$api, $contact, $product] = isSetup();

    $id = isInvoice($api, $contact, $product, '3')->assertCreated()->assertJsonPath('data.items.0.product_id', $product)->json('data.id');
    expect(isOnHand($api, $product))->toBe('7');

    $this->putJson("{$api}/sales/{$id}", [
        'contact_id' => $contact, 'issue_date' => '2026-12-10',
        'items' => [['description' => 'Door frame', 'quantity' => '4', 'unit_price' => '40', 'product_id' => $product]],
    ])->assertOk();
    expect(isOnHand($api, $product))->toBe('6');

    $this->postJson("{$api}/sales/{$id}/status", ['status' => 'void'])->assertOk();
    expect(isOnHand($api, $product))->toBe('10');
});

it('leaves stock alone for quotes, and refuses an invoice for more than is held', function () {
    [$api, $contact, $product] = isSetup();

    isInvoice($api, $contact, $product, '3', 'quote')->assertCreated();
    expect(isOnHand($api, $product))->toBe('10');

    isInvoice($api, $contact, $product, '11')->assertStatus(422)->assertJsonPath('code', 'not_enough_stock');
    expect(isOnHand($api, $product))->toBe('10');
    $this->getJson("{$api}/sales")->assertJsonCount(1, 'data.documents');
});

it('takes the stock when a quote becomes an invoice', function () {
    [$api, $contact, $product] = isSetup();
    $quote = isInvoice($api, $contact, $product, '2', 'quote')->assertCreated()->json('data.id');

    $this->postJson("{$api}/sales/{$quote}/convert", [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    expect(isOnHand($api, $product))->toBe('8');
});

it('rejects an unknown product on a line', function () {
    [$api, $contact] = isSetup();

    isInvoice($api, $contact, '01unknownproduct0000000000', '1')->assertUnprocessable();
});
