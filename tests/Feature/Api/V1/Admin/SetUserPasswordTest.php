<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Security\PasswordChanged;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

const SET_PASSWORD_REFERER = ['Referer' => 'http://localhost'];

function confirmedAdminSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

function setPasswordPayload(string $password = 'Brand-new-Passw0rd!'): array
{
    return ['password' => $password, 'password_confirmation' => $password];
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('an admin can set a user\'s password directly', function () {
    Notification::fake();
    $target = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($this->admin)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertNoContent();

    expect(Hash::check('Brand-new-Passw0rd!', $target->fresh()->password))->toBeTrue()
        ->and(Hash::check('old-password', $target->fresh()->password))->toBeFalse();
});

test('setting a password signs the user out everywhere and tells them', function () {
    Notification::fake();
    $target = User::factory()->create();
    $target->createToken('phone');

    $this->actingAs($this->admin)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertNoContent();

    expect($target->tokens()->count())->toBe(0);
    Notification::assertSentTo($target, PasswordChanged::class);
});

test('setting a password is audit-logged without the password', function () {
    Notification::fake();
    $target = User::factory()->create();

    $this->actingAs($this->admin)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertNoContent();

    $entry = AuditLog::where('event', 'admin.user.password_set')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($target->id)
        ->and(json_encode($entry->properties))->not->toContain('Brand-new');
});

test('the password must be confirmed', function () {
    $target = User::factory()->create();

    $this->actingAs($this->admin)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", ['password' => 'Brand-new-Passw0rd!', 'password_confirmation' => 'different'], SET_PASSWORD_REFERER)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

test('it needs a recently confirmed admin password', function () {
    $target = User::factory()->create();

    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertStatus(423);
});

test('an admin cannot set their own password this way', function () {
    $this->actingAs($this->admin)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$this->admin->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertUnprocessable();
});

test('it needs core.users.set_password — a user manager without it is refused', function () {
    $target = User::factory()->create();
    $manager = User::factory()->create();
    $role = Role::create(['name' => 'user-manager', 'guard_name' => 'web']);
    $role->givePermissionTo(['core.users.view', 'core.users.update', 'core.users.moderate']);
    $manager->assignRole($role);

    $this->actingAs($manager)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertForbidden();

    $role->givePermissionTo('core.users.set_password');
    Notification::fake();

    $this->actingAs($manager->fresh())->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$target->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertNoContent();
});

test('only a super-admin can set a super-admin\'s password', function () {
    $otherSuperAdmin = User::factory()->create();
    $otherSuperAdmin->assignRole('super-admin');
    $delegate = User::factory()->create();
    $role = Role::create(['name' => 'password-desk', 'guard_name' => 'web']);
    $role->givePermissionTo('core.users.set_password');
    $delegate->assignRole($role);

    $this->actingAs($delegate)->withSession(confirmedAdminSession())
        ->putJson("/api/v1/admin/users/{$otherSuperAdmin->id}/password", setPasswordPayload(), SET_PASSWORD_REFERER)
        ->assertForbidden();

    expect(Hash::check('Brand-new-Passw0rd!', $otherSuperAdmin->fresh()->password))->toBeFalse();
});
