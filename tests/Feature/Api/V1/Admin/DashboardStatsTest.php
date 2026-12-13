<?php

use App\Models\Role;
use App\Models\User;
use App\UserStatus;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('an admin can see user counts by status', function () {
    $admin = User::factory()->create(['status' => UserStatus::Active]);
    $admin->assignRole('super-admin');
    User::factory()->create(['status' => UserStatus::Active]);
    User::factory()->create(['status' => UserStatus::Suspended]);
    User::factory()->create(['status' => UserStatus::PendingVerification]);

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard-stats');

    $response->assertOk();
    expect($response->json('data.total_users'))->toBe(4);
    expect($response->json('data.by_status.active'))->toBe(2);
    expect($response->json('data.by_status.suspended'))->toBe(1);
    expect($response->json('data.by_status.pending_verification'))->toBe(1);
    expect($response->json('data.by_status.blocked'))->toBe(0);
});

test('a helpdesk (level2) user cannot see dashboard stats by default', function () {
    // `core.dashboard.view_overview` is its own standalone permission (not
    // implied by `core.users.view`/`core.users.moderate`) — level2 doesn't hold it
    // out of the box, matching "only shows once explicitly applied to the
    // role."
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)->getJson('/api/v1/admin/dashboard-stats')->assertForbidden();
});

test('granting core.dashboard.view_overview to a role makes the dashboard stats visible', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    Role::findByName('level2', 'web')->givePermissionTo('core.dashboard.view_overview');

    $this->actingAs($helpdesk->fresh())->getJson('/api/v1/admin/dashboard-stats')->assertOk();
});

test('a regular user cannot see dashboard stats', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/dashboard-stats')->assertForbidden();
});

test('two-factor and email-verified percentages are computed from the whole user base', function () {
    $admin = User::factory()->create([
        'status' => UserStatus::Active,
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);
    $admin->assignRole('super-admin');
    User::factory()->create(['email_verified_at' => null, 'two_factor_confirmed_at' => null]);
    User::factory()->create(['email_verified_at' => now(), 'two_factor_confirmed_at' => null]);
    User::factory()->create(['email_verified_at' => now(), 'two_factor_confirmed_at' => now()]);

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard-stats');

    $response->assertOk();
    expect($response->json('data.total_users'))->toBe(4);
    expect($response->json('data.email_verified_percentage'))->toBe(75);
    expect($response->json('data.two_factor_percentage'))->toBe(50);
});

test('the signup trend is zero-filled for every one of the last 14 days', function () {
    $admin = User::factory()->create(['status' => UserStatus::Active]);
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard-stats');

    $response->assertOk();
    $trend = $response->json('data.signup_trend');
    expect($trend)->toHaveCount(14);
    expect($trend[13]['date'])->toBe(now()->toDateString());
    expect(collect($trend)->sum('count'))->toBe(1);
});

test('a super-admin sees the permission-gated stats a level2 helpdesk user does not', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    // Grant only the base viewing permission directly — isolates the
    // per-field gating (roles_count etc.) from the core.dashboard.view_overview
    // gate covered by the tests above.
    $helpdesk->givePermissionTo('core.dashboard.view_overview');

    $adminResponse = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard-stats');
    $adminResponse->assertOk();
    expect($adminResponse->json('data'))->toHaveKeys([
        'roles_count', 'active_elevations_count', 'audit_events_last_24h', 'ip_allowlist_count',
    ]);

    $helpdeskResponse = $this->actingAs($helpdesk->fresh())->getJson('/api/v1/admin/dashboard-stats');
    $helpdeskResponse->assertOk();
    expect($helpdeskResponse->json('data'))->not->toHaveKeys([
        'roles_count', 'active_elevations_count', 'audit_events_last_24h', 'ip_allowlist_count',
    ]);
});
