<?php

use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(BusinessTaxonomySeeder::class);
});

function acSetup(): array
{
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Moyo Traders']);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $entry = app(EntryService::class)->create($business, $owner, $book, ['type' => 'in', 'amount' => '100', 'remarks' => 'first sale']);

    return [$owner, $business, $book, $entry];
}

function acStaff(array $permissions): User
{
    $role = Role::findOrCreate('ac-staff', 'web');
    $role->syncPermissions(array_map(fn ($p) => Permission::findOrCreate($p, 'web'), $permissions));
    $staff = User::factory()->create();
    $staff->assignRole($role);

    return $staff;
}

it('lets staff with view access list businesses, see books and read entries', function () {
    [, $business, $book] = acSetup();
    Sanctum::actingAs(acStaff(['cashbooks.admin.view']));

    $this->getJson('/api/v1/admin/cashbooks?search=moyo')->assertOk()->assertJsonPath('data.0.id', $business->ulid)->assertJsonPath('meta.total', 1);
    $this->getJson("/api/v1/admin/cashbooks/{$business->ulid}")->assertOk()->assertJsonPath('data.books.0.id', $book->ulid);
    $this->getJson("/api/v1/admin/cashbooks/{$business->ulid}/books/{$book->ulid}/entries")->assertOk()->assertJsonCount(1, 'data');
});

it('refuses staff without the permission, and view-only staff cannot change anything', function () {
    [, $business, $book, $entry] = acSetup();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/admin/cashbooks')->assertForbidden();

    Sanctum::actingAs(acStaff(['cashbooks.admin.view']));
    $this->patchJson("/api/v1/admin/cashbooks/{$business->ulid}/books/{$book->ulid}", ['name' => 'Renamed'])->assertForbidden();
    $this->deleteJson("/api/v1/admin/cashbooks/{$business->ulid}/books/{$book->ulid}/entries/{$entry->ulid}")->assertForbidden();
});

it('lets staff amend a cashbook and its entries, and records it', function () {
    [, $business, $book, $entry] = acSetup();
    $staff = acStaff(['cashbooks.admin.view', 'cashbooks.admin.manage']);
    Sanctum::actingAs($staff);
    $base = "/api/v1/admin/cashbooks/{$business->ulid}/books/{$book->ulid}";

    $this->patchJson($base, ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
    expect($book->fresh()->name)->toBe('Renamed');

    $this->patchJson("{$base}/entries/{$entry->ulid}", ['version' => $entry->version, 'amount' => '250', 'remarks' => 'corrected'])
        ->assertOk()->assertJsonPath('data.amount.amount_minor', 25000);
    expect($entry->fresh()->remarks)->toBe('corrected');

    $this->deleteJson("{$base}/entries/{$entry->ulid}")->assertNoContent();
    expect(Entry::query()->find($entry->id))->toBeNull();

    expect(\App\Models\AuditLog::query()->whereIn('event', ['admin.cashbook.book.updated', 'admin.cashbook.entry.updated', 'admin.cashbook.entry.deleted'])->count())->toBe(3);
});

it('cannot reach an entry through the wrong business', function () {
    [, , $book, $entry] = acSetup();
    [, $other] = acSetup();
    Sanctum::actingAs(acStaff(['cashbooks.admin.view', 'cashbooks.admin.manage']));

    $this->patchJson("/api/v1/admin/cashbooks/{$other->ulid}/books/{$book->ulid}/entries/{$entry->ulid}", ['version' => 1, 'amount' => '5'])->assertNotFound();
});
