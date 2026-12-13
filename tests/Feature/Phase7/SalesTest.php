<?php

use App\Models\Book;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function slSetup(): array
{
    Date::setTestNow('2026-12-10 09:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Sales '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Rufaro'])->assertCreated()->json('data.id');
    $book = Book::query()->forBusiness($business)->firstOrFail();

    return [$user, $business, $api, $contact, $book];
}

function slPost(string $url, array $body = [])
{
    return test()->postJson($url, $body, ['Idempotency-Key' => (string) Str::uuid()]);
}

function slDoc(string $contact, array $over = []): array
{
    return $over + [
        'kind' => 'invoice', 'contact_id' => $contact, 'issue_date' => '2026-12-10', 'due_date' => '2026-12-20', 'tax_rate' => '15',
        'items' => [['description' => 'Door frames', 'quantity' => '2.5', 'unit_price' => '40'], ['description' => 'Delivery', 'quantity' => '1', 'unit_price' => '15.50']],
    ];
}

it('numbers invoices, works out the figures and shows them under who owes me', function () {
    [, , $api, $contact] = slSetup();

    slPost("{$api}/sales", slDoc($contact))->assertCreated()
        ->assertJsonPath('data.number', 'INV-0001')
        ->assertJsonPath('data.items.0.total.amount_minor', 10000)
        ->assertJsonPath('data.subtotal.amount_minor', 11550)
        ->assertJsonPath('data.tax.amount_minor', 1733)
        ->assertJsonPath('data.total.amount_minor', 13283)
        ->assertJsonPath('data.balance.amount_minor', 13283)
        ->assertJsonPath('data.state', 'unpaid');
    slPost("{$api}/sales", slDoc($contact))->assertJsonPath('data.number', 'INV-0002');
    slPost("{$api}/sales", slDoc($contact, ['kind' => 'quote']))->assertJsonPath('data.number', 'QUO-0001');

    // A quote is not money owed.
    $this->getJson("{$api}/credit")->assertJsonPath('data.totals.receivable.outstanding.amount_minor', 26566);
    $this->getJson("{$api}/sales")->assertOk()->assertJsonPath('data.totals.unpaid.amount_minor', 26566)
        ->assertJsonPath('data.totals.open_quotes.amount_minor', 13283)->assertJsonPath('data.default_tax_rate', '15');

    slPost("{$api}/sales", slDoc($contact, ['items' => [['description' => 'Free', 'quantity' => '1', 'unit_price' => '0']]]))->assertUnprocessable();
    slPost("{$api}/sales", slDoc($contact, ['due_date' => '2026-12-01']))->assertUnprocessable()->assertJsonValidationErrors('due_date');
});

it('takes payments against the chosen invoice, gives receipts and fills a cashbook', function () {
    [, $business, $api, $contact, $book] = slSetup();
    $first = slPost("{$api}/sales", slDoc($contact, ['tax_rate' => '0']))->json('data.id');
    $second = slPost("{$api}/sales", slDoc($contact, ['tax_rate' => '0']))->json('data.id');

    slPost("{$api}/sales/{$second}/payments", ['amount' => '200'])->assertUnprocessable();
    $paid = slPost("{$api}/sales/{$second}/payments", ['amount' => '100', 'book_id' => $book->ulid])->assertCreated()
        ->assertJsonPath('data.state', 'part_paid')
        ->assertJsonPath('data.balance.amount_minor', 1550)
        ->assertJsonPath('data.editable', false)
        ->assertJsonPath('data.payments.0.receipt', 'RCT-0001')
        ->assertJsonPath('data.payments.0.book.id', $book->ulid)->json('data.payments.0.id');
    $this->getJson("{$api}/sales/{$first}")->assertJsonPath('data.balance.amount_minor', 11550);
    expect(Entry::query()->forBusiness($business)->sole()->remarks)->toBe('Payment for INV-0002');

    // Money recorded against the person, not an invoice, pays the oldest first.
    slPost("{$api}/credit/{$contact}", ['side' => 'receivable', 'kind' => 'payment', 'amount' => '115.50'])->assertCreated();
    $this->getJson("{$api}/sales/{$first}")->assertJsonPath('data.state', 'paid')->assertJsonCount(0, 'data.payments');
    $this->getJson("{$api}/sales/{$second}")->assertJsonPath('data.balance.amount_minor', 1550);

    // The invoice itself can only be removed by cancelling it.
    $charge = collect($this->getJson("{$api}/credit/{$contact}")->json('data.records'))->first(fn ($r) => $r['kind'] === 'charge' && $r['invoice']['id'] === $second);
    $this->deleteJson("{$api}/credit/{$contact}/{$charge['id']}")->assertStatus(422)->assertJsonPath('code', 'belongs_to_invoice');
    slPost("{$api}/sales/{$second}/status", ['status' => 'void'])->assertStatus(422)->assertJsonPath('code', 'invoice_paid');
    $this->deleteJson("{$api}/credit/{$contact}/{$paid}")->assertNoContent();
    slPost("{$api}/sales/{$second}/status", ['status' => 'void'])->assertOk()->assertJsonPath('data.state', 'void')->assertJsonPath('data.balance.amount_minor', 0);
    expect(Entry::query()->forBusiness($business)->count())->toBe(0);
});

it('turns a quote into one invoice, and shows only the document to someone with the link', function () {
    [, , $api, $contact] = slSetup();
    $quote = slPost("{$api}/sales", slDoc($contact, ['kind' => 'quote', 'notes' => 'Pay by EcoCash']))->json('data');

    $this->putJson("{$api}/sales/{$quote['id']}", slDoc($contact, ['tax_rate' => '0', 'notes' => 'Pay by EcoCash']))->assertOk()->assertJsonPath('data.total.amount_minor', 11550);
    $invoice = slPost("{$api}/sales/{$quote['id']}/convert")->assertCreated()
        ->assertJsonPath('data.number', 'INV-0001')->assertJsonPath('data.notes', 'Pay by EcoCash')->assertJsonPath('data.quote.number', 'QUO-0001')->json('data');
    slPost("{$api}/sales/{$quote['id']}/convert")->assertStatus(422);
    $this->deleteJson("{$api}/sales/{$quote['id']}")->assertStatus(422);

    app('auth')->forgetGuards();
    $shared = $this->getJson("/api/v1/public/documents/{$invoice['share_token']}")->assertOk()
        ->assertJsonPath('data.customer.name', 'Rufaro')->assertJsonPath('data.document.total.amount_minor', 11550);
    expect($shared->json('data.document'))->not->toHaveKeys(['id', 'share_token', 'contact']);
    $this->get("/api/v1/public/documents/{$invoice['share_token']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->getJson('/api/v1/public/documents/'.str_repeat('a', 40))->assertNotFound();

    $stranger = User::factory()->create();
    app(BusinessProvisioner::class)->create($stranger, ['name' => 'Other '.$stranger->id]);
    Sanctum::actingAs($stranger);
    $this->getJson("{$api}/sales/{$invoice['id']}")->assertNotFound();
});
