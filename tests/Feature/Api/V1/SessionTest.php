<?php

use App\Models\User;
use App\Services\SessionService;
use Illuminate\Support\Facades\DB;

const SESSION_REFERER = ['Referer' => 'http://localhost'];

// The suite forces SESSION_DRIVER=array (phpunit.xml) so sessions never
// touch the database; these tests query that table directly (the same
// technique Jetstream's own session management uses), so they need the
// real driver active to be testable at all.
beforeEach(fn () => config(['session.driver' => 'database']));

test('the service marks the matching session id as current', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => 'my-current-session',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/100.0',
        'payload' => base64_encode('irrelevant'),
        'last_activity' => now()->unix(),
    ]);

    $result = app(SessionService::class)->listFor($user, 'my-current-session', null);

    expect($result)->toHaveCount(1);
    expect($result->first())
        ->type->toBe('web')
        ->device->toBe('Chrome on Windows')
        ->is_current->toBeTrue();
});

test('sessions and bearer tokens are both listed', function () {
    $user = User::factory()->create();
    $user->createToken('My Phone');

    DB::table('sessions')->insert([
        'id' => 'other-session-id',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.1',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/100.0',
        'payload' => base64_encode('irrelevant'),
        'last_activity' => now()->subMinute()->unix(),
    ]);

    $response = $this->actingAs($user)->getJson('/api/v1/sessions', SESSION_REFERER);

    $response->assertOk();
    $sessions = collect($response->json('data'));

    expect($sessions->pluck('type')->unique()->sort()->values()->all())->toBe(['token', 'web']);

    $tokenEntry = $sessions->firstWhere('type', 'token');
    expect($tokenEntry['device'])->toBe('My Phone');
});

test('a web session can be revoked', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => 'revoke-me',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.1',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('irrelevant'),
        'last_activity' => now()->unix(),
    ]);

    $this->actingAs($user)
        ->deleteJson('/api/v1/sessions/web:revoke-me', [], SESSION_REFERER)
        ->assertOk();

    expect(DB::table('sessions')->where('id', 'revoke-me')->exists())->toBeFalse();
});

test('a bearer token can be revoked', function () {
    $user = User::factory()->create();
    $token = $user->createToken('My Phone');

    $this->actingAs($user)
        ->deleteJson("/api/v1/sessions/token:{$token->accessToken->id}", [], SESSION_REFERER)
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

test('a user cannot revoke another users session', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => 'owners-session',
        'user_id' => $owner->id,
        'ip_address' => '10.0.0.1',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('irrelevant'),
        'last_activity' => now()->unix(),
    ]);

    $this->actingAs($intruder)
        ->deleteJson('/api/v1/sessions/web:owners-session', [], SESSION_REFERER)
        ->assertOk();

    expect(DB::table('sessions')->where('id', 'owners-session')->exists())->toBeTrue();
});

test('revoking other sessions keeps the current one but removes everything else', function () {
    $user = User::factory()->create();
    $user->createToken('My Phone');

    DB::table('sessions')->insert([
        'id' => 'stale-session',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.1',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('irrelevant'),
        'last_activity' => now()->unix(),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/sessions/revoke-others', [], SESSION_REFERER)
        ->assertOk();

    expect(DB::table('sessions')->where('id', 'stale-session')->exists())->toBeFalse();
    expect($user->tokens()->count())->toBe(0);
    // The request's own session is written after the response is built, so
    // it's the only row left once the whole request/response cycle settles.
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);
});
