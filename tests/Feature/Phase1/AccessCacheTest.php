<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\BusinessMember;
use App\Models\User;
use App\Services\Businesses\BusinessAccess;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => $this->seed(BusinessTaxonomySeeder::class));

function acEmployee(): array
{
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Cache Co']);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $user = User::factory()->create();
    $member = BusinessMember::create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $user->id, 'role' => 'data_operator', 'can_view_totals' => false]);

    return [$user, $business, $book, $member];
}

it('checks what a person may do without touching the database after the first time', function () {
    [$user, $business, $book] = acEmployee();
    $access = app(BusinessAccess::class);
    $access->can($user, $business, 'entries.create', $book); // fills the cache

    DB::enableQueryLog();
    DB::flushQueryLog();

    foreach (range(1, 20) as $_) {
        expect($access->can($user, $business, 'entries.create', $book))->toBeTrue()
            ->and($access->can($user, $business, 'reports.view'))->toBeFalse()
            ->and($access->canAccessBook($user, $business, $book))->toBeTrue()
            ->and($access->visibleBookIds($user, $business))->toBe([$book->id])
            ->and($access->roleFor($user, $business))->toEqual(BusinessRole::from(BusinessRole::EMPLOYEE));
    }

    expect(DB::getQueryLog())->toBe([]);
});

it('notices at once when a role, a book assignment or a membership changes', function () {
    [$user, $business, $book, $member] = acEmployee();
    $access = app(BusinessAccess::class);

    expect($access->can($user, $business, 'reports.view'))->toBeFalse();
    $member->update(['role' => BusinessRole::from(BusinessRole::VIEWER)]);
    expect($access->can($user, $business, 'reports.view'))->toBeTrue()
        ->and($access->can($user, $business, 'entries.create'))->toBeFalse();

    $member->update(['role' => BusinessRole::from(BusinessRole::EMPLOYEE)]);
    expect($access->canAccessBook($user, $business, $book))->toBeTrue();
    BookMember::query()->where('user_id', $user->id)->get()->each->delete();
    expect($access->canAccessBook($user, $business, $book))->toBeFalse();

    $member->update(['status' => MemberStatus::Removed]);
    expect($access->roleFor($user, $business))->toBeNull();
});

it('tells the screens what a person may do in a business', function () {
    [$user, $business] = acEmployee();
    Sanctum::actingAs($user);

    $caps = $this->getJson("/api/v1/businesses/{$business->ulid}/my-access")->assertOk()->json('data.capabilities');

    expect($caps)->toContain('entries.create', 'books.view')->not->toContain('reports.view', 'team.manage');
});

it('offers the roles made on the Roles page when inviting, and applies what they allow', function () {
    $this->seed(\Database\Seeders\PermissionSeeder::class); // before acting as anyone: the guard is set per request
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Roles Co']);
    Sanctum::actingAs($owner);

    // Nothing yet: a role nobody has given business actions to is not offered.
    $this->postJson("/api/v1/businesses/{$business->ulid}/invitations", ['email' => 'clerk@example.test', 'role' => 'till-clerk'])->assertStatus(422);

    $role = \App\Models\Role::create(['name' => 'till-clerk', 'guard_name' => 'web']);
    $role->syncPermissions(['businesses.member.books_view', 'businesses.member.entries_create']);
    \App\Services\Businesses\TeamRoles::forget();

    $this->getJson("/api/v1/businesses/{$business->ulid}/roles")->assertOk()
        ->assertJsonFragment(['role' => 'till-clerk', 'assignable' => true])
        ->assertJsonFragment(['role' => 'accountant']);
    $this->postJson("/api/v1/businesses/{$business->ulid}/invitations", ['email' => 'clerk@example.test', 'role' => 'till-clerk'])->assertCreated();

    $user = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => 'till-clerk', 'status' => MemberStatus::Active, 'joined_at' => now()]);
    $access = app(BusinessAccess::class);
    expect($access->can($user, $business, 'entries.create'))->toBeTrue()
        ->and($access->can($user, $business, 'reports.view'))->toBeFalse();

    // Taking a permission off the role takes effect straight away.
    $role->syncPermissions(['businesses.member.books_view']);
    \App\Services\Businesses\TeamRoles::forget();
    expect($access->can($user, $business, 'entries.create'))->toBeFalse();
});
