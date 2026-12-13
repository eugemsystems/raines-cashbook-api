<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('an admin can fetch a single user with roles and direct permissions', function () {
    $target = User::factory()->create(['job_title' => 'Analyst']);
    $target->assignRole('level2');
    $target->givePermissionTo('core.audit.view');

    $response = $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}")->assertOk();

    expect($response->json('data.email'))->toBe($target->email)
        ->and($response->json('data.job_title'))->toBe('Analyst')
        ->and($response->json('data.roles'))->toBe(['level2'])
        ->and($response->json('data.permissions'))->toBe(['core.audit.view']);
});

test('a deleted user can still be opened so it can be restored', function () {
    $target = User::factory()->create();
    $target->delete();

    $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $target->id);
});

test('viewing a user needs core.users.view', function () {
    $target = User::factory()->create();

    $this->actingAs(User::factory()->create())->getJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
});

test('the user page is addressed by ulid and renders for someone allowed to view users', function () {
    $target = User::factory()->create();

    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get("/admin/users/{$target->ulid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/user-show')->where('userId', $target->id));

    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get("/admin/users/{$target->id}")
        ->assertNotFound();
});

test('the user page is forbidden without core.users.view', function () {
    $target = User::factory()->create();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get("/admin/users/{$target->ulid}")
        ->assertForbidden();
});

test('creating a user stores the optional profile fields too', function () {
    $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/users', [
        'name' => 'Full Profile',
        'email' => 'full-profile@example.com',
        'phone' => '+260 970 000 000',
        'job_title' => 'Accountant',
        'bio' => 'Keeps the books.',
        'roles' => ['level2'],
    ])->assertCreated();

    $created = User::where('email', 'full-profile@example.com')->firstOrFail();

    expect($created->phone)->toBe('+260 970 000 000')
        ->and($created->job_title)->toBe('Accountant')
        ->and($created->bio)->toBe('Keeps the books.')
        ->and($created->hasRole('level2'))->toBeTrue()
        ->and($response->json('data.ulid'))->toBe($created->ulid);
});

test('the add-user page needs core.users.create', function () {
    $session = ['auth.password_confirmed_at' => now()->unix()];

    $this->actingAs($this->admin)->withSession($session)->get('/admin/users/create')
        ->assertOk()->assertInertia(fn ($page) => $page->component('admin/user-create'));

    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $this->actingAs($helpdesk)->withSession($session)->get('/admin/users/create')->assertForbidden();
});
