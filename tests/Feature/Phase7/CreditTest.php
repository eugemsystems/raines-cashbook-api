<?php

use App\Models\Book;
use App\Models\CreditRecord;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function crSetup(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Credit '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Tariro'])->assertCreated()->json('data.id');
    $book = Book::query()->forBusiness($business)->firstOrFail();

    return [$user, $business, $api, $contact, $book];
}

function crAdd(string $url, array $body)
{
    return test()->postJson($url, $body, ['Idempotency-Key' => (string) Str::uuid()]);
}

it('keeps what each person owes, settling the oldest credit first', function () {
    Date::setTestNow('2026-12-10 09:00:00');
    [, $business, $api, $contact] = crSetup();
    $url = "{$api}/credit/{$contact}";

    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '100', 'happened_on' => '2026-11-01', 'due_on' => '2026-12-01'])->assertCreated();
    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '50', 'happened_on' => '2026-12-05', 'due_on' => '2026-12-20'])->assertCreated();
    crAdd($url, ['side' => 'receivable', 'kind' => 'payment', 'amount' => '70'])->assertCreated()
        ->assertJsonPath('data.sides.receivable.balance.amount_minor', 8000)
        ->assertJsonPath('data.sides.receivable.overdue.amount_minor', 3000)
        ->assertJsonPath('data.sides.receivable.due_on', '2026-12-01')
        ->assertJsonPath('data.sides.payable.balance.amount_minor', 0);

    crAdd($url, ['side' => 'payable', 'kind' => 'charge', 'amount' => '20'])->assertCreated();

    $this->getJson("{$api}/credit")->assertOk()
        ->assertJsonPath('data.totals.receivable.outstanding.amount_minor', 8000)
        ->assertJsonPath('data.totals.receivable.overdue.amount_minor', 3000)
        ->assertJsonPath('data.totals.payable.outstanding.amount_minor', 2000)
        ->assertJsonCount(2, 'data.people')
        ->assertJsonPath('data.people.0.side', 'receivable');

    // Credit is not a cash movement.
    expect(Entry::query()->forBusiness($business)->count())->toBe(0);

    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '5', 'happened_on' => '2026-12-05', 'due_on' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('due_on');
    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '0'])->assertUnprocessable();
});

it('writes a payment into a cashbook and follows that entry afterwards', function () {
    [, $business, $api, $contact, $book] = crSetup();
    $url = "{$api}/credit/{$contact}";
    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '100'])->assertCreated();

    crAdd($url, ['side' => 'receivable', 'kind' => 'charge', 'amount' => '1', 'book_id' => $book->ulid])->assertUnprocessable();
    $paid = crAdd($url, ['side' => 'receivable', 'kind' => 'payment', 'amount' => '40', 'book_id' => $book->ulid])->assertCreated()
        ->assertJsonPath('data.sides.receivable.balance.amount_minor', 6000)
        ->assertJsonPath('data.records.0.book.id', $book->ulid)->json('data.records.0.id');

    $entry = Entry::query()->forBusiness($business)->sole();
    expect($entry->type->key())->toBe('in')->and($entry->amount_minor)->toBe(4000)->and($entry->remarks)->toBe('Payment from Tariro');
    $entryUrl = "{$api}/books/{$book->ulid}/entries/{$entry->ulid}";

    $this->patchJson($entryUrl, ['amount' => '25', 'version' => 1])->assertOk();
    $this->getJson($url)->assertJsonPath('data.sides.receivable.balance.amount_minor', 7500)->assertJsonPath('data.records.0.amount.amount_minor', 2500);

    $this->deleteJson($entryUrl, ['version' => 2])->assertSuccessful();
    $this->getJson($url)->assertJsonPath('data.sides.receivable.balance.amount_minor', 10000)->assertJsonPath('data.records.0.counted', false);

    $this->postJson("{$entryUrl}/restore")->assertSuccessful();
    $this->deleteJson("{$url}/{$paid}")->assertNoContent();
    expect(Entry::query()->forBusiness($business)->count())->toBe(0)->and(CreditRecord::query()->forBusiness($business)->count())->toBe(1);
});

it('keeps a contact with a balance, and keeps credit private to the business', function () {
    [, , $api, $contact] = crSetup();
    $url = "{$api}/credit/{$contact}";
    crAdd($url, ['side' => 'payable', 'kind' => 'charge', 'amount' => '10'])->assertCreated();

    $this->deleteJson("{$api}/contacts/{$contact}")->assertStatus(422)->assertJsonPath('code', 'contact_has_balance');
    crAdd($url, ['side' => 'payable', 'kind' => 'payment', 'amount' => '10'])->assertCreated();
    $this->deleteJson("{$api}/contacts/{$contact}")->assertNoContent();
    $this->getJson("{$api}/credit")->assertJsonCount(0, 'data.people');

    $stranger = User::factory()->create();
    app(BusinessProvisioner::class)->create($stranger, ['name' => 'Other '.$stranger->id]);
    Sanctum::actingAs($stranger);
    $this->getJson("{$api}/credit")->assertNotFound();
});
