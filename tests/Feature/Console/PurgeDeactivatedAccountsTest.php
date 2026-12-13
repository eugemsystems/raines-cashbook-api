<?php

use App\Models\AuditLog;
use App\Models\User;
use App\UserStatus;

test('purges accounts deactivated past the grace period', function () {
    config(['compliance.deletion_grace_period_days' => 30]);

    $user = User::factory()->create();
    $user->forceFill([
        'status' => UserStatus::Deactivated,
        'deactivated_at' => now()->subDays(31),
        'deleted_at' => now()->subDays(31),
    ])->save();

    $this->artisan('accounts:purge-deactivated')->assertSuccessful();

    expect(User::withTrashed()->find($user->id))->toBeNull();
});

test('does not purge accounts still within the grace period', function () {
    config(['compliance.deletion_grace_period_days' => 30]);

    $user = User::factory()->create();
    $user->forceFill([
        'status' => UserStatus::Deactivated,
        'deactivated_at' => now()->subDays(10),
        'deleted_at' => now()->subDays(10),
    ])->save();

    $this->artisan('accounts:purge-deactivated')->assertSuccessful();

    expect(User::withTrashed()->find($user->id))->not->toBeNull();
});

test('does not purge active, suspended, or blocked accounts', function () {
    config(['compliance.deletion_grace_period_days' => 30]);

    $active = User::factory()->create(['status' => UserStatus::Active]);
    $suspended = User::factory()->create(['status' => UserStatus::Suspended]);
    $blocked = User::factory()->create(['status' => UserStatus::Blocked]);

    $this->artisan('accounts:purge-deactivated')->assertSuccessful();

    expect(User::find($active->id))->not->toBeNull();
    expect(User::find($suspended->id))->not->toBeNull();
    expect(User::find($blocked->id))->not->toBeNull();
});

test('the audit log entry survives the hard delete', function () {
    config(['compliance.deletion_grace_period_days' => 30]);

    $user = User::factory()->create();
    $user->forceFill([
        'status' => UserStatus::Deactivated,
        'deactivated_at' => now()->subDays(31),
        'deleted_at' => now()->subDays(31),
    ])->save();
    $userId = $user->id;
    $userLabel = "{$user->name} <{$user->email}>";

    $this->artisan('accounts:purge-deactivated')->assertSuccessful();

    expect(User::withTrashed()->find($userId))->toBeNull();

    $entry = AuditLog::where('event', 'account.hard_deleted')->first();

    expect($entry)->not->toBeNull();
    expect($entry->subject_id)->toBe($userId);
    expect($entry->subject_label)->toBe($userLabel);
});
