<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => $this->seed(BusinessTaxonomySeeder::class));

function feSetup(): array
{
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Fleet '.$owner->id]);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $driver = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $driver->id, 'role' => BusinessRole::from(BusinessRole::FIELD_STAFF), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $driver->id, 'role' => 'data_operator', 'can_view_totals' => false]);

    return [$owner, $business, $book, $driver];
}

it('puts company money spent in the field straight into the cashbook', function () {
    [, $business, $book, $driver] = feSetup();
    Sanctum::actingAs($driver);

    $this->postJson("/api/v1/businesses/{$business->ulid}/field-expenses", ['amount' => 20, 'description' => 'Fuel to Mutare', 'paid_from' => 'company', 'book_id' => $book->ulid])
        ->assertCreated()->assertJsonPath('data.status', 'recorded');

    expect(Entry::count())->toBe(1)->and(Entry::first()->remarks)->toContain('Fuel to Mutare');
});

it('owes a driver their own money and posts nothing until they are paid back', function () {
    [$owner, $business, $book, $driver] = feSetup();
    Sanctum::actingAs($driver);
    $url = "/api/v1/businesses/{$business->ulid}/field-expenses";

    $this->postJson($url, ['amount' => 12.5, 'description' => 'Parking', 'paid_from' => 'own_pocket'])->assertCreated()->assertJsonPath('data.status', 'owed');
    $this->postJson($url, ['amount' => 7.5, 'description' => 'Lunch on the road', 'paid_from' => 'own_pocket'])->assertCreated();
    expect(Entry::count())->toBe(0);
    $this->getJson($url)->assertOk()->assertJsonPath('meta.owed.USD', '20.00');
    $this->getJson("{$url}/owed")->assertForbidden(); // the driver cannot see or pay anyone

    Sanctum::actingAs($owner);
    $owed = $this->getJson("{$url}/owed")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.owed.USD', '20.00')->json('data.0');
    $this->postJson("{$url}/reimburse/{$owed['id']}", ['book_id' => $book->ulid])->assertOk()->assertJsonPath('data.paid.USD', '20.00');

    expect(Entry::count())->toBe(1)->and(Entry::first()->remarks)->toContain('Paid back')->toContain('Parking');
    $this->getJson("{$url}/owed")->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("{$url}/reimburse/{$owed['id']}", ['book_id' => $book->ulid])->assertStatus(422);
});

it('keeps field staff to the cashbooks they were given', function () {
    [, $business, , $driver] = feSetup();
    $other = Book::create(['business_id' => $business->id, 'name' => 'Head office', 'currency' => $business->currency]);
    Sanctum::actingAs($driver);

    $this->postJson("/api/v1/businesses/{$business->ulid}/field-expenses", ['amount' => 5, 'description' => 'x', 'paid_from' => 'company', 'book_id' => $other->ulid])->assertNotFound();
    $this->getJson("/api/v1/businesses/{$business->ulid}/books")->assertOk()->assertJsonMissing(['name' => 'Head office']);
});

it('does not let ordinary staff record field expenses', function () {
    [, $business] = feSetup();
    $clerk = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $clerk->id, 'role' => BusinessRole::from(BusinessRole::VIEWER), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    Sanctum::actingAs($clerk);

    $this->postJson("/api/v1/businesses/{$business->ulid}/field-expenses", ['amount' => 5, 'description' => 'x', 'paid_from' => 'own_pocket'])->assertForbidden();
});
