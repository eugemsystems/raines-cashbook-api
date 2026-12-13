<?php

use App\Models\User;
use App\UserStatus;
use Database\Seeders\RoleSeeder;

// Named distinctly from other admin test files' identical helpers — Pest
// test files share one global function/const namespace, so identically
// named top-level declarations collide across files.
const HELPDESK_TEST_REFERER = ['Referer' => 'http://localhost'];

function helpdeskTestConfirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('a helpdesk (level2) user can list and moderate users, but not manage them', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $target = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($helpdesk)->getJson('/api/v1/admin/users')->assertOk();

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();
    expect($target->fresh()->status)->toBe(UserStatus::Suspended);

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/reactivate")->assertOk();
    expect($target->fresh()->status)->toBe(UserStatus::Active);

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/reset-password")->assertOk();
    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/sessions/revoke")->assertOk();
});

test('a helpdesk user can reach the users admin page but not audit log or elevations pages', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->get('/admin/users')
        ->assertOk();

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->get('/admin/audit-log')
        ->assertForbidden();

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->get('/admin/elevations')
        ->assertForbidden();
});

test('a helpdesk user cannot create, update, delete, or manage roles for users', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $target = User::factory()->create();

    $this->actingAs($helpdesk)->postJson('/api/v1/admin/users', [
        'name' => 'New Person',
        'email' => 'new-person@example.com',
    ])->assertForbidden();

    $this->actingAs($helpdesk)
        ->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'Changed'])
        ->assertForbidden();

    $this->actingAs($helpdesk)
        ->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['level3']])
        ->assertForbidden();

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$target->id}", [], HELPDESK_TEST_REFERER)
        ->assertForbidden();

    expect($target->fresh()->status)->not->toBe(UserStatus::Deactivated);
});

test('a helpdesk user cannot bulk delete but can bulk suspend and reactivate', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $targets = User::factory()->count(2)->create(['status' => UserStatus::Active]);

    $this->actingAs($helpdesk)
        ->postJson('/api/v1/admin/users/bulk-suspend', ['user_ids' => $targets->pluck('id')->all()])
        ->assertOk();

    foreach ($targets as $target) {
        expect($target->fresh()->status)->toBe(UserStatus::Suspended);
    }

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->postJson('/api/v1/admin/users/bulk-delete', ['user_ids' => $targets->pluck('id')->all()], HELPDESK_TEST_REFERER)
        ->assertForbidden();
});

test('a helpdesk user cannot impersonate or disable two-factor for other users', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $target = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($helpdesk)
        ->postJson("/api/v1/auth/impersonate/{$target->id}", ['reason' => 'Support ticket'])
        ->assertForbidden();

    $this->actingAs($helpdesk)
        ->withSession(helpdeskTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$target->id}/two-factor", [], HELPDESK_TEST_REFERER)
        ->assertForbidden();
});

test('a plain user without the level2 role cannot view or moderate users', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/users')->assertForbidden();
    $this->actingAs($user)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertForbidden();
});

test('the authenticated user resource exposes the correct ability flags per role', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $plain = User::factory()->create();

    $this->actingAs($superAdmin)->getJson('/api/v1/user')->assertOk()->assertJson(['data' => [
        'can_view_users' => true,
        'can_moderate_users' => true,
        'can_manage_settings' => true,
    ]]);

    // level1 is an ordinary role: broad user administration by default, but
    // no settings or role management.
    $this->actingAs($level1)->getJson('/api/v1/user')->assertOk()->assertJson(['data' => [
        'can_view_users' => true,
        'can_moderate_users' => true,
        'can_manage_settings' => false,
        'can_manage_roles' => false,
    ]]);

    $this->actingAs($helpdesk)->getJson('/api/v1/user')->assertOk()->assertJson(['data' => [
        'can_view_users' => true,
        'can_moderate_users' => true,
        'can_manage_settings' => false,
    ]]);

    $this->actingAs($plain)->getJson('/api/v1/user')->assertOk()->assertJson(['data' => [
        'can_view_users' => false,
        'can_moderate_users' => false,
        'can_manage_settings' => false,
    ]]);
});
