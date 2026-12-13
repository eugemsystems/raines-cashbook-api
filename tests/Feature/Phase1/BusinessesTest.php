<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessInvitation;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use App\Services\Businesses\BusinessAccess;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\ModuleManager;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** A person who has been given the right to set up businesses. */
function setupUser(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('businesses.setup.create', 'web'));

    return $user;
}

function makeOwner(array $attrs = []): array
{
    $user = User::factory()->create($attrs);
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business];
}

function addMember(Business $business, BusinessRole $role, ?User $user = null): User
{
    $user ??= User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => $role, 'status' => MemberStatus::Active, 'joined_at' => now()]);

    return $user;
}

function biz(Business $b, string $suffix = ''): string
{
    return "/api/v1/businesses/{$b->ulid}{$suffix}";
}

// ---------------------------------------------------------------- provisioning

it('refuses to set up a business for someone who was not given the permission', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/businesses', ['name' => 'Nope'])->assertForbidden();
    $this->getJson('/api/v1/me/context')->assertOk()->assertJsonPath('data.can_create_business', false);

    expect(Business::where('owner_id', $user->id)->count())->toBe(0);
});

it('lets a person with the permission set up a business, making them its primary admin', function () {
    $user = setupUser();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/businesses', ['name' => 'Tendai Moyo'])->assertStatus(201);

    $business = Business::where('owner_id', $user->id)->firstOrFail();

    expect($business->name)->toBe('Tendai Moyo')
        ->and($business->currency)->toBe('USD')
        ->and($business->memberCount())->toBe(1)
        ->and(app(BusinessAccess::class)->roleFor($user, $business))->toEqual(BusinessRole::from(BusinessRole::PRIMARY_ADMIN));
});

it('provisioning is idempotent', function () {
    $user = User::factory()->create();
    $a = app(BusinessProvisioner::class)->provisionFor($user);
    $b = app(BusinessProvisioner::class)->provisionFor($user);

    expect($a->id)->toBe($b->id)->and(Business::count())->toBe(1);
});

it('does not give an admin-created staff account a workspace', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/admin/users', ['name' => 'Staff Person', 'email' => 'staff@example.com', 'roles' => []])
        ->assertStatus(201);

    expect(Business::count())->toBe(0);
})->skip(fn () => ! Role::where('name', 'super-admin')->exists(), 'roles are not seeded');

it('skips the workspace when signing up to accept an invitation', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    $this->postJson(biz($business, '/invitations'), ['email' => 'new@example.com', 'role' => 'employee'])->assertCreated();

    $token = null;
    Notification::assertSentOnDemand(BusinessInvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Invitee', 'email' => 'new@example.com', 'invitation_token' => $token,
        'password' => 'Str0ng-Passw0rd!x', 'password_confirmation' => 'Str0ng-Passw0rd!x',
    ])->assertSuccessful();

    expect(Business::where('owner_id', User::where('email', 'new@example.com')->value('id'))->count())->toBe(0);
});

// ---------------------------------------------------------------- tenant isolation

it('404s a non-member on every tenant route (existence is not revealed)', function () {
    [$ownerA, $a] = makeOwner();
    [$ownerB] = makeOwner();
    Sanctum::actingAs($ownerB);

    $this->getJson(biz($a))->assertNotFound();
    $this->patchJson(biz($a), ['name' => 'Hacked'])->assertNotFound();
    $this->getJson(biz($a, '/members'))->assertNotFound();
    $this->getJson(biz($a, '/invitations'))->assertNotFound();
    $this->postJson(biz($a, '/invitations'), ['email' => 'x@example.com', 'role' => 'admin'])->assertNotFound();
    $this->postJson(biz($a, '/transfer-ownership'), ['password' => 'password', 'user_id' => $ownerB->ulid])->assertNotFound();
    $this->deleteJson(biz($a), ['password' => 'password', 'confirm_name' => $a->name])->assertNotFound();

    expect($a->fresh()->name)->toBe($a->name);
});

it('gives staff / super-admin no bypass to a client business', function () {
    [, $business] = makeOwner();
    $staff = User::factory()->create();
    Sanctum::actingAs($staff);

    $this->getJson(biz($business))->assertNotFound();
});

it('never lists another tenant business, and suspended or removed members lose access', function () {
    [$owner, $a] = makeOwner();
    [, $b] = makeOwner();
    $employee = addMember($a, BusinessRole::from(BusinessRole::EMPLOYEE));
    Sanctum::actingAs($employee);

    $ids = collect($this->getJson('/api/v1/businesses')->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toBe([$a->ulid])->and($ids)->not->toContain($b->ulid);

    BusinessMember::where('user_id', $employee->id)->update(['status' => 'suspended']);
    $this->getJson(biz($a))->assertNotFound();

    BusinessMember::where('user_id', $employee->id)->update(['status' => 'removed']);
    $this->getJson(biz($a))->assertNotFound();
});

it('404s a soft-deleted business', function () {
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    $business->delete();

    $this->getJson(biz($business))->assertNotFound();
});

it('every route with a {business} parameter is behind business.member', function () {
    $checked = 0;

    foreach (app('router')->getRoutes() as $route) {
        if (str_contains($route->uri(), '{business')) {
            $checked++;
            expect($route->gatherMiddleware())->toContain('business.member');
        }
    }

    expect($checked)->toBeGreaterThan(5);
});

// ---------------------------------------------------------------- roles & capabilities

it('enforces the capability matrix', function () {
    [$owner, $business] = makeOwner();
    $admin = addMember($business, BusinessRole::from(BusinessRole::ADMIN));
    $accountant = addMember($business, BusinessRole::from(BusinessRole::ACCOUNTANT));
    $employee = addMember($business, BusinessRole::from(BusinessRole::EMPLOYEE));

    $can = fn (User $u, string $c) => app(BusinessAccess::class)->can($u, $business, $c);

    expect($can($owner, 'business.delete'))->toBeTrue()
        ->and($can($admin, 'business.delete'))->toBeFalse()
        ->and($can($admin, 'team.manage'))->toBeTrue()
        ->and($can($accountant, 'team.manage'))->toBeFalse()
        ->and($can($accountant, 'reports.view'))->toBeTrue()
        ->and($can($accountant, 'business.billing'))->toBeFalse()
        ->and($can($employee, 'reports.view'))->toBeFalse()
        ->and($can($employee, 'entries.create'))->toBeTrue()
        ->and($can($employee, 'entries.update.any'))->toBeFalse();
});

it('lets employees read but not manage', function () {
    [, $business] = makeOwner();
    $employee = addMember($business, BusinessRole::from(BusinessRole::EMPLOYEE));
    Sanctum::actingAs($employee);

    $this->getJson(biz($business))->assertOk()->assertJsonPath('data.my_role', 'employee');
    $this->patchJson(biz($business), ['name' => 'X'])->assertForbidden();
    $this->getJson(biz($business, '/members'))->assertForbidden();
    $this->postJson(biz($business, '/invitations'), ['email' => 'a@example.com', 'role' => 'employee'])->assertForbidden();
});

it('lets admins edit the profile but not delete or transfer', function () {
    [, $business] = makeOwner();
    $admin = addMember($business, BusinessRole::from(BusinessRole::ADMIN));
    Sanctum::actingAs($admin);

    $this->patchJson(biz($business), ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->deleteJson(biz($business), ['password' => 'password', 'confirm_name' => 'Renamed'])->assertForbidden();
    $this->postJson(biz($business, '/transfer-ownership'), ['password' => 'password', 'user_id' => $admin->ulid])->assertForbidden();
});

it('exposes the role matrix', function () {
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);

    $roles = collect($this->getJson(biz($business, '/roles'))->assertOk()->json('data'))->pluck('role');
    expect($roles->all())->toBe(['primary_admin', 'admin', 'accountant', 'bookkeeper', 'employee', 'viewer', 'field_staff']);
});

it('the database allows only one live primary admin per business', function () {
    [, $business] = makeOwner();
    $other = User::factory()->create();

    expect(fn () => BusinessMember::create(['business_id' => $business->id, 'user_id' => $other->id, 'role' => BusinessRole::from(BusinessRole::PRIMARY_ADMIN), 'status' => MemberStatus::Active]))
        ->toThrow(QueryException::class);
});

// ---------------------------------------------------------------- business CRUD & profile strength

it('creates additional businesses and reports profile strength', function () {
    $this->seed(BusinessTaxonomySeeder::class);
    $user = setupUser();
    Sanctum::actingAs($user);
    $category = BusinessCategory::first();

    $response = $this->postJson('/api/v1/businesses', [
        'name' => 'Corner Shop', 'business_category_id' => $category->ulid, 'currency' => 'ZAR', 'city' => 'Harare',
    ])->assertCreated();

    $response->assertJsonPath('data.currency', 'ZAR')->assertJsonPath('data.my_role', 'primary_admin');
    expect($response->json('data.profile_strength'))->toBe(10 + 15 + 10)
        ->and($response->json('data.incomplete_fields'))->toContain('phone', 'email');

    $id = $response->json('data.id');
    $this->patchJson("/api/v1/businesses/{$id}", ['phone' => '+263771234567', 'email' => 'shop@example.com'])
        ->assertOk()->assertJsonPath('data.profile_strength', 10 + 15 + 10 + 10 + 10);
});

it('rejects an unsupported currency and a foreign taxonomy id', function () {
    Sanctum::actingAs(setupUser());

    $this->postJson('/api/v1/businesses', ['name' => 'X', 'currency' => 'XXX'])->assertUnprocessable();
    $this->postJson('/api/v1/businesses', ['name' => 'X', 'business_category_id' => '01JNOTREAL'])->assertUnprocessable();
});

it('does not allow business_id or owner_id to be mass-assigned through the profile update', function () {
    [$owner, $business] = makeOwner();
    $other = User::factory()->create();
    Sanctum::actingAs($owner);

    $this->patchJson(biz($business), ['owner_id' => $other->id, 'name' => 'Same'])->assertOk();

    expect($business->fresh()->owner_id)->toBe($owner->id);
});

it('serves the Add-Business taxonomy', function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Sanctum::actingAs(User::factory()->create());

    $data = $this->getJson('/api/v1/business-taxonomy')->assertOk()->json('data');

    expect($data['categories'])->not->toBeEmpty()->and($data['types'])->not->toBeEmpty();
});

// ---------------------------------------------------------------- deletion

it('requires the password and the typed name to delete, and soft-deletes', function () {
    [$owner, $business] = makeOwner(['password' => 'secret-pass-123']);
    Sanctum::actingAs($owner);

    $this->deleteJson(biz($business), ['password' => 'wrong', 'confirm_name' => $business->name])->assertUnprocessable();
    $this->deleteJson(biz($business), ['password' => 'secret-pass-123', 'confirm_name' => 'nope'])->assertUnprocessable()->assertJsonPath('code', 'name_mismatch');
    $this->deleteJson(biz($business), ['password' => 'secret-pass-123', 'confirm_name' => $business->name])->assertNoContent();

    expect(Business::withTrashed()->find($business->id)->trashed())->toBeTrue();
});

// ---------------------------------------------------------------- ownership transfer

it('transfers ownership to an existing admin', function () {
    Notification::fake();
    [$owner, $business] = makeOwner(['password' => 'secret-pass-123']);
    $admin = addMember($business, BusinessRole::from(BusinessRole::ADMIN));
    Sanctum::actingAs($owner);

    $this->postJson(biz($business, '/transfer-ownership'), ['password' => 'secret-pass-123', 'user_id' => $admin->ulid])
        ->assertOk()->assertJsonPath('data.my_role', 'admin');

    $access = app(BusinessAccess::class);
    expect($business->fresh()->owner_id)->toBe($admin->id)
        ->and($access->roleFor($admin, $business))->toEqual(BusinessRole::from(BusinessRole::PRIMARY_ADMIN))
        ->and($access->roleFor($owner, $business))->toEqual(BusinessRole::from(BusinessRole::ADMIN));
});

it('refuses transfer with a wrong password, or to a non-admin, or to an outsider', function () {
    [$owner, $business] = makeOwner(['password' => 'secret-pass-123']);
    $employee = addMember($business, BusinessRole::from(BusinessRole::EMPLOYEE));
    $outsider = User::factory()->create();
    Sanctum::actingAs($owner);

    $this->postJson(biz($business, '/transfer-ownership'), ['password' => 'bad', 'user_id' => $employee->ulid])->assertUnprocessable();
    $this->postJson(biz($business, '/transfer-ownership'), ['password' => 'secret-pass-123', 'user_id' => $employee->ulid])
        ->assertUnprocessable()->assertJsonPath('code', 'target_not_admin');
    $this->postJson(biz($business, '/transfer-ownership'), ['password' => 'secret-pass-123', 'user_id' => $outsider->ulid])
        ->assertUnprocessable()->assertJsonPath('code', 'target_not_admin');

    expect($business->fresh()->owner_id)->toBe($owner->id);
});

// ---------------------------------------------------------------- members

it('lets an admin change roles but never touch the primary admin or themselves', function () {
    [$owner, $business] = makeOwner();
    $admin = addMember($business, BusinessRole::from(BusinessRole::ADMIN));
    $employee = addMember($business, BusinessRole::from(BusinessRole::EMPLOYEE));
    Sanctum::actingAs($admin);

    $this->patchJson(biz($business, "/members/{$employee->ulid}"), ['role' => 'accountant'])->assertOk()->assertJsonPath('data.role', 'accountant');
    $this->patchJson(biz($business, "/members/{$employee->ulid}"), ['role' => 'primary_admin'])->assertUnprocessable();
    $this->patchJson(biz($business, "/members/{$owner->ulid}"), ['role' => 'employee'])->assertUnprocessable()->assertJsonPath('code', 'primary_admin_protected');
    $this->patchJson(biz($business, "/members/{$admin->ulid}"), ['role' => 'employee'])->assertUnprocessable()->assertJsonPath('code', 'cannot_modify_self');
    $this->deleteJson(biz($business, "/members/{$owner->ulid}"))->assertUnprocessable();
});

it('only the primary admin can change another admin', function () {
    [$owner, $business] = makeOwner();
    $adminA = addMember($business, BusinessRole::from(BusinessRole::ADMIN));
    $adminB = addMember($business, BusinessRole::from(BusinessRole::ADMIN));

    Sanctum::actingAs($adminA);
    $this->patchJson(biz($business, "/members/{$adminB->ulid}"), ['role' => 'employee'])->assertUnprocessable()->assertJsonPath('code', 'admin_protected');

    Sanctum::actingAs($owner);
    $this->patchJson(biz($business, "/members/{$adminB->ulid}"), ['role' => 'employee'])->assertOk();
});

it('removes a member, revoking access and clearing their last business', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    $employee = addMember($business, BusinessRole::from(BusinessRole::EMPLOYEE));
    $employee->forceFill(['last_business_id' => $business->id])->save();

    Sanctum::actingAs($owner);
    $this->deleteJson(biz($business, "/members/{$employee->ulid}"))->assertNoContent();

    expect(app(BusinessAccess::class)->membership($employee, $business))->toBeNull()
        ->and($employee->fresh()->last_business_id)->toBeNull();
    $this->getJson(biz($business, '/members'))->assertOk()->assertJsonCount(1, 'data');
});

it('cannot reach a member of a different business by their user id', function () {
    [$ownerA, $a] = makeOwner();
    [, $b] = makeOwner();
    $victim = addMember($b, BusinessRole::from(BusinessRole::EMPLOYEE));
    Sanctum::actingAs($ownerA);

    $this->patchJson(biz($a, "/members/{$victim->ulid}"), ['role' => 'admin'])->assertNotFound();
    $this->deleteJson(biz($a, "/members/{$victim->ulid}"))->assertNotFound();
});

// ---------------------------------------------------------------- invitations

function inviteAndCaptureToken($test, Business $business, string $email, string $role = 'employee'): array
{
    $response = $test->postJson(biz($business, '/invitations'), ['email' => $email, 'role' => $role])->assertCreated();
    $token = null;
    Notification::assertSentOnDemand(BusinessInvitationNotification::class, function ($n) use (&$token, $email) {
        if ($n->invitation->email === strtolower($email)) {
            $token = $n->token;
        }

        return true;
    });

    return [$response->json('data.id'), $token];
}

it('runs the invite → accept flow', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    [$invitationId, $token] = inviteAndCaptureToken($this, $business, 'Helper@Example.com', 'accountant');

    expect(BusinessInvitation::first()->token_hash)->not->toBe($token)->and(BusinessInvitation::first()->token_hash)->toHaveLength(64);

    $invitee = User::factory()->create(['email' => 'helper@example.com']);
    Sanctum::actingAs($invitee);
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('data.my_role', 'accountant');

    expect(app(BusinessAccess::class)->roleFor($invitee, $business))->toEqual(BusinessRole::from(BusinessRole::ACCOUNTANT))
        ->and($invitee->fresh()->last_business_id)->toBe($business->id);

    // single use
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertUnprocessable()->assertJsonPath('code', 'invitation_invalid');
});

it('gives an invited employee the chosen cashbooks, and lets the team screen change them', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    $first = Book::query()->forBusiness($business)->firstOrFail();
    $second = Book::create(['business_id' => $business->id, 'name' => 'Till 2', 'created_by' => $owner->id]);
    Sanctum::actingAs($owner);

    $response = $this->postJson(biz($business, '/invitations'), ['email' => 'clerk@example.com', 'role' => 'employee', 'book_ids' => [$first->ulid]])->assertCreated();
    $token = null;
    Notification::assertSentOnDemand(BusinessInvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });
    expect($response->json('data.book_ids'))->toBe([$first->ulid]);

    $clerk = User::factory()->create(['email' => 'clerk@example.com']);
    Sanctum::actingAs($clerk);
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk();
    $access = app(BusinessAccess::class);
    expect($access->canAccessBook($clerk, $business, $first))->toBeTrue()
        ->and($access->canAccessBook($clerk, $business, $second))->toBeFalse()
        ->and($access->can($clerk, $business, 'entries.create', $first))->toBeTrue();

    // The team screen lists the books, and can swap them for view-only access with totals.
    Sanctum::actingAs($owner);
    $listed = collect($this->getJson(biz($business, '/members'))->assertOk()->json('data'))->firstWhere('id', $clerk->ulid);
    expect($listed['books'])->toBe([['book_id' => $first->ulid, 'role' => 'data_operator', 'can_view_totals' => false]]);

    $this->putJson(biz($business, "/members/{$clerk->ulid}/books"), ['books' => [['book_id' => $second->ulid, 'role' => 'viewer', 'can_view_totals' => true]]])
        ->assertOk()->assertJsonPath('data.0.book_id', $second->ulid)->assertJsonCount(1, 'data');
    expect($access->canAccessBook($clerk, $business, $first))->toBeFalse()
        ->and($access->canAccessBook($clerk, $business, $second))->toBeTrue()
        ->and($access->can($clerk, $business, 'entries.create', $second))->toBeFalse()
        ->and($access->can($clerk, $business, 'totals.view', $second))->toBeTrue();

    // Books of another business, and people outside this one, are refused; employees cannot do it.
    [, $other] = makeOwner();
    $foreign = Book::query()->forBusiness($other)->firstOrFail();
    $this->putJson(biz($business, "/members/{$clerk->ulid}/books"), ['books' => [['book_id' => $foreign->ulid]]])->assertUnprocessable();
    $this->putJson(biz($business, '/members/'.User::factory()->create()->ulid.'/books'), ['books' => []])->assertNotFound();
    Sanctum::actingAs($clerk);
    $this->putJson(biz($business, "/members/{$clerk->ulid}/books"), ['books' => [['book_id' => $first->ulid]]])->assertForbidden();
});

it('refuses an invitation for the wrong account, a bad token, an expired one and a revoked one', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    [$id, $token] = inviteAndCaptureToken($this, $business, 'right@example.com');

    Sanctum::actingAs(User::factory()->create(['email' => 'wrong@example.com']));
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertUnprocessable()->assertJsonPath('code', 'invitation_email_mismatch');
    $this->postJson('/api/v1/invitations/accept', ['token' => 'not-a-token'])->assertUnprocessable();

    $right = User::factory()->create(['email' => 'right@example.com']);
    Sanctum::actingAs($right);
    $this->travel(8)->days();
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertUnprocessable()->assertJsonPath('code', 'invitation_invalid');
    $this->travelBack();

    Sanctum::actingAs($owner);
    [$id2, $token2] = inviteAndCaptureToken($this, $business, 'right@example.com');
    $this->deleteJson(biz($business, "/invitations/{$id2}"))->assertNoContent();
    $listed = collect($this->getJson(biz($business, '/invitations'))->assertOk()->json('data'))->firstWhere('id', $id2);
    expect($listed['status'])->toBe('revoked')->and($listed['revoked_at'])->not->toBeNull();
    Sanctum::actingAs($right);
    $this->postJson('/api/v1/invitations/accept', ['token' => $token2])->assertUnprocessable();
});

it('a new invitation replaces the old one, and resend rotates the token', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    [$id1, $token1] = inviteAndCaptureToken($this, $business, 'dup@example.com');
    [$id2, $token2] = inviteAndCaptureToken($this, $business, 'dup@example.com', 'admin');

    expect(BusinessInvitation::whereNull('revoked_at')->count())->toBe(1);

    $this->postJson(biz($business, "/invitations/{$id2}/resend"))->assertOk();
    $newToken = null;
    Notification::assertSentOnDemand(BusinessInvitationNotification::class, function ($n) use (&$newToken) {
        $newToken = $n->token;

        return true;
    });

    Sanctum::actingAs(User::factory()->create(['email' => 'dup@example.com']));
    $this->postJson('/api/v1/invitations/accept', ['token' => $token2])->assertUnprocessable();
    $this->postJson('/api/v1/invitations/accept', ['token' => $newToken])->assertOk();
});

it('cannot invite as primary admin, nor someone already a member, nor use another business invitation id', function () {
    Notification::fake();
    [$owner, $a] = makeOwner();
    [, $b] = makeOwner();
    $member = addMember($a, BusinessRole::from(BusinessRole::EMPLOYEE));
    Sanctum::actingAs($owner);

    $this->postJson(biz($a, '/invitations'), ['email' => 'x@example.com', 'role' => 'primary_admin'])->assertUnprocessable();
    $this->postJson(biz($a, '/invitations'), ['email' => $member->email, 'role' => 'employee'])->assertUnprocessable()->assertJsonPath('code', 'already_member');

    [$idB] = [BusinessInvitation::create([
        'business_id' => $b->id, 'email' => 'y@example.com', 'role' => 'employee',
        'token_hash' => hash('sha256', 'z'), 'expires_at' => now()->addDay(),
    ])->ulid];
    $this->deleteJson(biz($a, "/invitations/{$idB}"))->assertNotFound();
    $this->postJson(biz($a, "/invitations/{$idB}/resend"))->assertNotFound();
});

it('does not leak the token hash through the API', function () {
    Notification::fake();
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    inviteAndCaptureToken($this, $business, 'q@example.com');

    $json = $this->getJson(biz($business, '/invitations'))->assertOk()->getContent();
    expect($json)->not->toContain('token');
});

// ---------------------------------------------------------------- me

it('returns app-bootstrap context and remembers the last business', function () {
    [$owner, $a] = makeOwner();
    $b = app(BusinessProvisioner::class)->create($owner, ['name' => 'Second']);
    [, $foreign] = makeOwner();
    Sanctum::actingAs($owner);

    $this->putJson('/api/v1/me/last-business', ['business_id' => $b->ulid])->assertNoContent();
    $this->putJson('/api/v1/me/last-business', ['business_id' => $foreign->ulid])->assertNotFound();

    $data = $this->getJson('/api/v1/me/context')->assertOk()->json('data');
    expect($data['last_business_id'])->toBe($b->ulid)
        ->and($data['businesses'])->toHaveCount(2)
        ->and($data['onboarding_completed_at'])->toBeNull();

    $this->postJson('/api/v1/me/onboarding/complete')->assertNoContent();
    expect($owner->fresh()->onboarding_completed_at)->not->toBeNull();
});

it('404s the business routes while the module is disabled', function () {
    [$owner, $business] = makeOwner();
    Sanctum::actingAs($owner);
    app(ModuleManager::class)->setEnabled('businesses', false);

    $this->getJson(biz($business))->assertNotFound();
    $this->getJson('/api/v1/me/context')->assertNotFound();
});

// ---------------------------------------------------------------- currency

it('locks the main currency once there are amounts, and relabels only when the owner types the name', function () {
    [$user, $business] = makeOwner();
    Sanctum::actingAs($user);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $this->getJson(biz($business))->assertOk()->assertJsonPath('data.currency_locked', false);
    $this->postJson(biz($business, "/books/{$book->ulid}/entries"), ['type' => 'in', 'amount' => '12.50'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $this->getJson(biz($business))->assertOk()->assertJsonPath('data.currency_locked', true);

    // A plain change is refused: nothing is relabelled by accident.
    $this->patchJson(biz($business), ['currency' => 'ZAR'])->assertStatus(422)->assertJsonPath('code', 'currency_locked');
    $this->patchJson(biz($business), ['currency' => 'ZAR', 'currency_confirm_name' => 'wrong name'])->assertStatus(422)->assertJsonPath('code', 'currency_confirm');
    expect($business->fresh()->currency)->toBe('USD');

    $this->patchJson(biz($business), ['currency' => 'ZAR', 'currency_confirm_name' => $business->name])->assertOk()->assertJsonPath('data.currency', 'ZAR');
    expect(AuditLog::query()->where('event', 'business.currency_relabelled')->exists())->toBeTrue();

    $entry = Entry::query()->forBusiness($business)->firstOrFail();
    expect($entry->currency)->toBe('ZAR')->and($entry->amount_minor)->toBe(1250)->and($entry->base_amount_minor)->toBe(1250)
        ->and(MoneyAccount::query()->forBusiness($business)->pluck('currency')->unique()->all())->toBe(['ZAR']);

    // New entries need no exchange rate afterwards.
    $this->postJson(biz($business, "/books/{$book->ulid}/entries"), ['type' => 'out', 'amount' => '1'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
});

it('refuses to change the currency when an entry is in a foreign currency', function () {
    [$user, $business] = makeOwner();
    Sanctum::actingAs($user);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $this->postJson(biz($business, "/books/{$book->ulid}/entries"), ['type' => 'in', 'amount' => '5'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    DB::table('entries')->where('business_id', $business->id)->update(['currency' => 'EUR']);

    $this->patchJson(biz($business), ['currency' => 'ZAR', 'name' => 'Renamed'])->assertStatus(422)->assertJsonPath('code', 'currency_locked');

    expect($business->fresh()->currency)->toBe('USD')->and($business->fresh()->name)->not->toBe('Renamed');
});
