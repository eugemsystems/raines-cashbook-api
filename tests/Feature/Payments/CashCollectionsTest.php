<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BusinessMember;
use App\Models\CashCollection;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => $this->seed(BusinessTaxonomySeeder::class));

function ccSetup(): array
{
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Cash '.$owner->id]);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $clerk = User::factory()->create(); // can ask for cash, cannot hand it out
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $clerk->id, 'role' => BusinessRole::from(BusinessRole::BOOKKEEPER), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);

    return [$owner, $business, $book, $clerk, $employee];
}

it('files a request, shows the code once, and only posts cash out when the right code is checked', function () {
    [$owner, $business, $book, $clerk] = ccSetup();
    $url = "/api/v1/businesses/{$business->ulid}/cash-collections";

    Sanctum::actingAs($clerk);
    $made = $this->postJson($url, ['collector_name' => 'Tendai', 'amount' => 150, 'book_id' => $book->ulid, 'notes' => 'Fuel for the trucks'])->assertCreated()->assertJsonStructure(['otp', 'otp_expires_at', 'data' => ['id']]);
    $otp = $made->json('otp');
    expect($otp)->toMatch('/^\d{6}$/')->and(CashCollection::first()->otp_hash)->not->toBe($otp)->and(Entry::count())->toBe(0);
    $this->getJson($url)->assertOk()->assertJsonMissingPath('data.0.otp')->assertJsonMissingPath('data.0.otp_hash');
    $this->postJson("{$url}/{$made->json('data.id')}/issue", ['otp' => $otp])->assertForbidden(); // the person who asks cannot hand it over

    Sanctum::actingAs($owner);
    $id = $made->json('data.id');
    $this->postJson("{$url}/{$id}/issue", ['otp' => '000000'])->assertStatus(422)->assertJsonValidationErrors('otp');
    expect(Entry::count())->toBe(0);
    $this->postJson("{$url}/{$id}/issue", ['otp' => $otp])->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.issued_by', $owner->name);

    $entry = Entry::firstOrFail();
    expect($entry->remarks)->toContain('Cash collection')->toContain('Tendai')->toContain('Fuel for the trucks');
    $this->postJson("{$url}/{$id}/issue", ['otp' => $otp])->assertStatus(422); // cannot be issued twice
    expect(Entry::count())->toBe(1);
});

it('locks a request after too many wrong codes and gives a fresh code on request', function () {
    [$owner, $business, $book] = ccSetup();
    $url = "/api/v1/businesses/{$business->ulid}/cash-collections";
    Sanctum::actingAs($owner);
    $made = $this->postJson($url, ['collector_name' => 'Ruva', 'amount' => 20, 'book_id' => $book->ulid])->assertCreated();
    $id = $made->json('data.id');

    foreach (range(1, 4) as $i) {
        $this->postJson("{$url}/{$id}/issue", ['otp' => '111111'])->assertStatus(422)->assertJsonValidationErrors('otp');
    }
    $this->postJson("{$url}/{$id}/issue", ['otp' => '111111'])->assertStatus(422)->assertJsonPath('code', 'collection_locked');
    $this->postJson("{$url}/{$id}/issue", ['otp' => $made->json('otp')])->assertStatus(422); // even the right code is refused while locked

    $fresh = $this->postJson("{$url}/{$id}/new-code")->assertOk()->json('otp');
    $this->postJson("{$url}/{$id}/issue", ['otp' => $made->json('otp')])->assertStatus(422); // the old code no longer works
    $this->postJson("{$url}/{$id}/issue", ['otp' => $fresh])->assertOk()->assertJsonPath('data.status', 'issued');
});

it('refuses a code that has run out and lets a new one be made', function () {
    [$owner, $business, $book] = ccSetup();
    $url = "/api/v1/businesses/{$business->ulid}/cash-collections";
    Sanctum::actingAs($owner);
    $made = $this->postJson($url, ['collector_name' => 'Ruva', 'amount' => 20, 'book_id' => $book->ulid])->assertCreated();
    $id = $made->json('data.id');

    $this->travel(16)->minutes();
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.status', 'expired');
    $this->postJson("{$url}/{$id}/issue", ['otp' => $made->json('otp')])->assertStatus(422)->assertJsonPath('code', 'code_expired');
    $fresh = $this->postJson("{$url}/{$id}/new-code")->assertOk()->json('otp');
    $this->postJson("{$url}/{$id}/issue", ['otp' => $fresh])->assertOk();
});

it('can be cancelled, shows requesters only their own, and keeps everyone else out', function () {
    [$owner, $business, $book, $clerk, $employee] = ccSetup();
    $url = "/api/v1/businesses/{$business->ulid}/cash-collections";

    Sanctum::actingAs($owner);
    $this->postJson($url, ['collector_name' => 'Owner request', 'amount' => 5, 'book_id' => $book->ulid])->assertCreated();
    Sanctum::actingAs($clerk);
    $mine = $this->postJson($url, ['collector_name' => 'Clerk request', 'amount' => 6, 'book_id' => $book->ulid])->assertCreated()->json('data.id');

    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.collector_name', 'Clerk request');
    $this->postJson("{$url}/{$mine}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

    Sanctum::actingAs($owner);
    $this->getJson($url)->assertOk()->assertJsonCount(2, 'data'); // the person who can issue sees all
    $theirs = CashCollection::where('collector_name', 'Owner request')->first();
    Sanctum::actingAs($clerk);
    $this->postJson("{$url}/{$theirs->ulid}/cancel")->assertNotFound(); // not theirs

    Sanctum::actingAs($employee);
    $this->getJson($url)->assertForbidden();
    $this->postJson($url, ['collector_name' => 'X', 'amount' => 1, 'book_id' => $book->ulid])->assertForbidden();
});
