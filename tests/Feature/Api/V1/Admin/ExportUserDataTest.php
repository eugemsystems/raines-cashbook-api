<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SocialAccount;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('an admin with core.users.export can download a user\'s data', function () {
    $target = User::factory()->create();
    SocialAccount::create(['user_id' => $target->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

    $response = $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}/export")->assertOk();

    $response->assertHeader('Content-Disposition', 'attachment; filename="user-'.$target->ulid.'-data.json"');
    $data = $response->json('data');

    expect($data['profile']['email'])->toBe($target->email)
        ->and($data['social_accounts'])->toHaveCount(1)
        ->and($data)->toHaveKeys(['profile', 'roles', 'social_accounts', 'passkeys', 'sessions', 'audit_log']);
});

test('the export never includes secrets', function () {
    $target = User::factory()->create(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()]);

    $json = $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}/export")->getContent();

    expect($json)->not->toContain('password')
        ->and($json)->not->toContain('two_factor_secret')
        ->and($json)->not->toContain((string) $target->getAuthPassword());
});

test('a deleted user can still be exported', function () {
    $target = User::factory()->create();
    $target->delete();

    $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}/export")->assertOk();
});

test('the export is recorded in the audit log against the admin and the user', function () {
    $target = User::factory()->create();

    $this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$target->id}/export")->assertOk();

    $entry = AuditLog::where('event', 'admin.user.data_exported')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($target->id);
});

test('nobody can download data without core.users.export — not even the user themselves or a user manager', function () {
    $target = User::factory()->create();
    $manager = User::factory()->create();
    $role = Role::create(['name' => 'user-manager', 'guard_name' => 'web']);
    $role->givePermissionTo(['core.users.view', 'core.users.update', 'core.users.delete']);
    $manager->assignRole($role);

    $this->actingAs($target)->getJson("/api/v1/admin/users/{$target->id}/export")->assertForbidden();
    $this->actingAs($manager)->getJson("/api/v1/admin/users/{$target->id}/export")->assertForbidden();
    $role->givePermissionTo('core.users.export');
    $this->actingAs($manager->fresh())->getJson("/api/v1/admin/users/{$target->id}/export")->assertOk();
});

test('a guest cannot download anyone\'s data', function () {
    $target = User::factory()->create();

    $this->getJson("/api/v1/admin/users/{$target->id}/export")->assertUnauthorized();
});

test('the old self-service export no longer exists', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/profile/export')->assertNotFound();
});
