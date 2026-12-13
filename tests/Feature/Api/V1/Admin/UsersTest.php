<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\Auth\QueuedResetPassword;
use App\Notifications\Auth\QueuedVerifyEmail;
use App\UserStatus;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;

// Named distinctly from TwoFactorManagementTest's identical helpers — Pest
// test files share one global function/const namespace, so identically
// named top-level declarations collide across files.
const ADMIN_TEST_REFERER = ['Referer' => 'http://localhost'];

function adminTestConfirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('a super-admin can list users', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    User::factory()->count(3)->create();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/users');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(4);
});

test('listing users can search by name or email', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    User::factory()->create(['name' => 'Findable Person', 'email' => 'other@example.com']);
    User::factory()->create(['name' => 'Someone Else', 'email' => 'findable@example.com']);
    User::factory()->create(['name' => 'Nobody Relevant', 'email' => 'nobody@example.com']);

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/users?search=findable');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

test('a regular user cannot list users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/users')->assertForbidden();
});

test('a guest cannot list users', function () {
    $this->getJson('/api/v1/admin/users')->assertUnauthorized();
});

test('a super-admin can create a user with roles', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/users', [
        'name' => 'New Person',
        'email' => 'new-person@example.com',
        'roles' => ['level2'],
    ]);

    $response->assertCreated();
    $created = User::where('email', 'new-person@example.com')->first();
    expect($created)->not->toBeNull();
    expect($created->hasRole('level2'))->toBeTrue();

    Notification::assertSentTo($created, QueuedResetPassword::class);
});

test('creating a user without verify_email sends the normal verification email', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->postJson('/api/v1/admin/users', [
        'name' => 'New Person',
        'email' => 'new-person@example.com',
    ])->assertCreated();

    $created = User::where('email', 'new-person@example.com')->first();
    expect($created->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($created, QueuedVerifyEmail::class);
});

test('creating a user with verify_email marks it verified and sends no verification email', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/users', [
        'name' => 'Pre-verified Person',
        'email' => 'pre-verified@example.com',
        'verify_email' => true,
    ]);

    $response->assertCreated();
    $created = User::where('email', 'pre-verified@example.com')->first();
    expect($created->hasVerifiedEmail())->toBeTrue();
    Notification::assertNotSentTo($created, QueuedVerifyEmail::class);
    // The password-reset invite is unrelated to email verification and
    // still goes out either way — only the verify_email notification is skipped.
    Notification::assertSentTo($created, QueuedResetPassword::class);
});

test('creating a user rejects a duplicate email', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $existing = User::factory()->create();

    $this->actingAs($admin)->postJson('/api/v1/admin/users', [
        'name' => 'Duplicate',
        'email' => $existing->email,
    ])->assertUnprocessable();
});

test('a super-admin can update a user profile', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $response = $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$target->id}", [
        'name' => 'Updated Name',
        'job_title' => 'Updated Title',
        'bio' => 'Updated bio',
    ]);

    $response->assertOk();
    expect($target->fresh()->name)->toBe('Updated Name');
    expect($target->fresh()->job_title)->toBe('Updated Title');
    expect($target->fresh()->bio)->toBe('Updated bio');
});

test('a super-admin can suspend and reactivate a user', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();
    expect($target->fresh()->status)->toBe(UserStatus::Suspended);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/reactivate")->assertOk();
    expect($target->fresh()->status)->toBe(UserStatus::Active);
});

test('a super-admin can block a user, which revokes all sessions immediately', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active]);
    $target->createToken('device');

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/block")->assertOk();

    expect($target->fresh()->status)->toBe(UserStatus::Blocked);
    expect($target->fresh()->tokens()->count())->toBe(0);
});

test('reactivate brings a blocked user back to active', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Blocked]);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/reactivate")->assertOk();

    expect($target->fresh()->status)->toBe(UserStatus::Active);
});

test('an admin cannot block their own account', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$admin->id}/block")
        ->assertUnprocessable();

    expect($admin->fresh()->status)->not->toBe(UserStatus::Blocked);
});

test('a helpdesk (level2) user cannot block a user, only suspend', function () {
    $this->seed(RoleSeeder::class);
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $target = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/block")->assertForbidden();
    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();
});

test('a blocked user cannot sign in', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active, 'password' => 'password']);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/block")->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'email' => $target->email,
        'password' => 'password',
    ])->assertUnprocessable();
});

test('a suspended user cannot sign in', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active, 'password' => 'password']);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'email' => $target->email,
        'password' => 'password',
    ])->assertUnprocessable();
});

test('an admin cannot suspend their own account', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$admin->id}/suspend")
        ->assertUnprocessable();

    expect($admin->fresh()->status)->not->toBe(UserStatus::Suspended);
});

test('a super-admin can trigger a password reset for a user', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/reset-password")->assertOk();

    Notification::assertSentTo($target, QueuedResetPassword::class);
});

test('a super-admin can mark a user\'s email as verified without sending a notification', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['email_verified_at' => null]);

    $response = $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/verify-email");

    $response->assertOk();
    expect($target->fresh()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
    expect(AuditLog::where('event', 'admin.user.email_verified')->exists())->toBeTrue();
});

test('marking an already-verified email is a no-op and is not logged again', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/verify-email")->assertOk();

    expect(AuditLog::where('event', 'admin.user.email_verified')->count())->toBe(0);
});

test('a helpdesk (level2) user can mark a user\'s email as verified', function () {
    $this->seed(RoleSeeder::class);
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');
    $target = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/verify-email")->assertOk();

    expect($target->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('a regular user cannot mark a user\'s email as verified', function () {
    $user = User::factory()->create();
    $target = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($user)->postJson("/api/v1/admin/users/{$target->id}/verify-email")->assertForbidden();

    expect($target->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a super-admin can revoke all sessions for a user', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();
    $target->createToken('device');

    expect($target->tokens()->count())->toBe(1);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/sessions/revoke")->assertOk();

    expect($target->tokens()->count())->toBe(0);
});

test('disabling a user\'s two-factor requires a recently confirmed admin password', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/users/{$target->id}/two-factor")
        ->assertStatus(423);

    $this->actingAs($admin)
        ->withSession(adminTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$target->id}/two-factor", [], ADMIN_TEST_REFERER)
        ->assertNoContent();

    expect($target->fresh()->two_factor_secret)->toBeNull();
});

test('an admin cannot disable their own two-factor through this endpoint', function () {
    $admin = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->withSession(adminTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$admin->id}/two-factor", [], ADMIN_TEST_REFERER)
        ->assertUnprocessable();

    expect($admin->fresh()->two_factor_secret)->not->toBeNull();
});

test('a super-admin can update a user\'s roles', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();
    $target->assignRole('level2');

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['level1']])
        ->assertOk();

    expect($target->fresh()->hasRole('level1'))->toBeTrue();
    expect($target->fresh()->hasRole('level2'))->toBeFalse();
});

test('removing the last super-admin role is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/users/{$admin->id}/roles", ['roles' => ['level2']])
        ->assertUnprocessable();

    expect($admin->fresh()->hasRole('super-admin'))->toBeTrue();
});

test('a super-admin can delete another user, which deactivates and signs them out', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active]);
    $target->createToken('device');

    $this->actingAs($admin)
        ->withSession(adminTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$target->id}", [], ADMIN_TEST_REFERER)
        ->assertNoContent();

    expect($target->fresh()->status)->toBe(UserStatus::Deactivated);
    expect($target->fresh()->tokens()->count())->toBe(0);
});

test('an admin cannot delete their own account through this endpoint', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->withSession(adminTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$admin->id}", [], ADMIN_TEST_REFERER)
        ->assertUnprocessable();
});

test('deleting the last super-admin is rejected', function () {
    $levelOneAdmin = User::factory()->create();
    $levelOneAdmin->assignRole('level1');
    $onlySuperAdmin = User::factory()->create();
    $onlySuperAdmin->assignRole('super-admin');

    $this->actingAs($levelOneAdmin)
        ->withSession(adminTestConfirmSession())
        ->deleteJson("/api/v1/admin/users/{$onlySuperAdmin->id}", [], ADMIN_TEST_REFERER)
        ->assertUnprocessable();

    expect($onlySuperAdmin->fresh()->status)->not->toBe(UserStatus::Deactivated);
});
