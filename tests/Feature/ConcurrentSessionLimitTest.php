<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const CONCURRENT_SESSION_REFERER = ['Referer' => 'http://localhost'];

test('with no limit configured, logging in does not touch existing tokens', function () {
    $user = User::factory()->create(['password' => 'password']);
    $user->tokens()->create([
        'name' => 'old-device',
        'token' => hash('sha256', 'old-token'),
        'abilities' => ['*'],
        'created_at' => now()->subDays(2),
        'last_used_at' => now()->subDays(2),
    ]);

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

    expect($user->tokens()->count())->toBe(2);
});

test('once a limit is set, the oldest bearer token is revoked to make room for a new login', function () {
    Setting::set('security.max_concurrent_sessions', '2');
    $user = User::factory()->create(['password' => 'password']);
    // created_at/last_used_at aren't in PersonalAccessToken's fillable list,
    // so create() silently drops them — forceFill() is required to
    // backdate them for this test.
    $oldest = $user->tokens()->create(['name' => 'oldest-device', 'token' => hash('sha256', 'oldest-token'), 'abilities' => ['*']]);
    $oldest->forceFill(['created_at' => now()->subDays(3), 'last_used_at' => now()->subDays(3)])->save();
    $newer = $user->tokens()->create(['name' => 'newer-device', 'token' => hash('sha256', 'newer-token'), 'abilities' => ['*']]);
    $newer->forceFill(['created_at' => now()->subDay(), 'last_used_at' => now()->subDay()])->save();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

    expect($user->tokens()->find($oldest->id))->toBeNull();
    expect($user->tokens()->find($newer->id))->not->toBeNull();
    expect($user->tokens()->count())->toBe(2);
});

test('once a limit is set, the oldest session is revoked to make room for a new stateful login', function () {
    Setting::set('security.max_concurrent_sessions', '2');
    $user = User::factory()->create(['password' => 'password']);

    $oldestId = (string) Str::random(40);
    DB::table('sessions')->insert([
        'id' => $oldestId,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.1',
        'user_agent' => 'oldest',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->subDays(3)->timestamp,
    ]);
    $newerId = (string) Str::random(40);
    DB::table('sessions')->insert([
        'id' => $newerId,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.2',
        'user_agent' => 'newer',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->subDay()->timestamp,
    ]);

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], CONCURRENT_SESSION_REFERER)
        ->assertOk();

    expect(DB::table('sessions')->where('id', $oldestId)->exists())->toBeFalse();
    expect(DB::table('sessions')->where('id', $newerId)->exists())->toBeTrue();
});
