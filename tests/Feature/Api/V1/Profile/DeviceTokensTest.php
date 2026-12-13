<?php

use App\Models\DeviceToken;
use App\Models\User;

test('a user can register a device token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/profile/device-tokens', [
        'token' => 'fcm-token-123',
        'platform' => 'android',
    ])->assertNoContent();

    expect(DeviceToken::where('token', 'fcm-token-123')->where('user_id', $user->id)->exists())->toBeTrue();
});

test('registering an existing token reassigns it instead of duplicating', function () {
    $originalOwner = User::factory()->create();
    $newOwner = User::factory()->create();
    DeviceToken::create(['user_id' => $originalOwner->id, 'token' => 'shared-device', 'platform' => 'ios']);

    $this->actingAs($newOwner)->postJson('/api/v1/profile/device-tokens', [
        'token' => 'shared-device',
        'platform' => 'ios',
    ])->assertNoContent();

    expect(DeviceToken::where('token', 'shared-device')->count())->toBe(1);
    expect(DeviceToken::where('token', 'shared-device')->first()->user_id)->toBe($newOwner->id);
});

test('registering a device token validates the platform', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/profile/device-tokens', [
        'token' => 'x',
        'platform' => 'windows-phone',
    ])->assertUnprocessable();
});

test('a user can unregister their own device token', function () {
    $user = User::factory()->create();
    DeviceToken::create(['user_id' => $user->id, 'token' => 'to-remove', 'platform' => 'android']);

    $this->actingAs($user)->deleteJson('/api/v1/profile/device-tokens', ['token' => 'to-remove'])
        ->assertNoContent();

    expect(DeviceToken::where('token', 'to-remove')->exists())->toBeFalse();
});

test('unregistering does not remove another user\'s device token', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    DeviceToken::create(['user_id' => $owner->id, 'token' => 'not-yours', 'platform' => 'android']);

    $this->actingAs($intruder)->deleteJson('/api/v1/profile/device-tokens', ['token' => 'not-yours'])
        ->assertNoContent();

    expect(DeviceToken::where('token', 'not-yours')->exists())->toBeTrue();
});

test('device tokens are removed when the owning user is deleted', function () {
    $user = User::factory()->create();
    DeviceToken::create(['user_id' => $user->id, 'token' => 'cascade-me', 'platform' => 'android']);

    $user->forceDelete();

    expect(DeviceToken::where('token', 'cascade-me')->exists())->toBeFalse();
});
