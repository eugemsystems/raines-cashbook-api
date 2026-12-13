<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    Role::findOrCreate('super-admin');
});

test('admin actions on a user are recorded in the audit log', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();

    $entry = AuditLog::where('event', 'admin.user.suspended')->first();

    expect($entry)->not->toBeNull();
    expect($entry->causer_id)->toBe($admin->id);
    expect($entry->subject_type)->toBe($target->getMorphClass());
    expect($entry->subject_id)->toBe($target->id);
});

test('a super-admin can list and filter the audit log', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();
    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/reactivate")->assertOk();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/audit-log');
    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);

    $filtered = $this->actingAs($admin)->getJson('/api/v1/admin/audit-log?event=admin.user.suspended');
    $filtered->assertOk();
    expect($filtered->json('data'))->toHaveCount(1);

    $byUser = $this->actingAs($admin)->getJson("/api/v1/admin/audit-log?user_id={$target->id}");
    $byUser->assertOk();
    expect($byUser->json('data'))->toHaveCount(2);
});

test('a regular user cannot view the audit log', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/audit-log')->assertForbidden();
});

test('audit log entries cannot be updated or deleted', function () {
    $entry = AuditLog::create(['event' => 'test.event']);

    expect(fn () => $entry->update(['event' => 'changed']))
        ->toThrow(LogicException::class);

    expect(fn () => $entry->delete())
        ->toThrow(LogicException::class);
});

test('an audit log entry survives even after the causer user is deleted', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();

    $entry = AuditLog::where('event', 'admin.user.suspended')->first();
    $causerName = $entry->causer_name;

    $admin->delete();

    $entry->refresh();
    expect($entry->causer_name)->toBe($causerName);
});
