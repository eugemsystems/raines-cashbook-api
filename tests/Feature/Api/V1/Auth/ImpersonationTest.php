<?php

use App\ImpersonationMode;
use App\Models\AuditLog;
use App\Models\ImpersonationLog;
use App\Models\Role;
use App\Models\User;

// Impersonation is session-only (see ImpersonationService) — every request
// here needs a Referer Sanctum recognizes as a stateful domain, or
// EnsureFrontendRequestsAreStateful never attaches a session at all.
//
// Laravel's test client does NOT carry cookies between separate postJson()
// calls (no automatic cookie-jar replay — see MakesHttpRequests::call()),
// so a real response's session write from one call is never visible to a
// later, separate call. Tests that need "already impersonating" state seed
// it directly via withSession(), the same reliable pattern this codebase
// already uses for step-up password confirmation (see TwoFactorManagementTest).
const IMPERSONATION_TEST_REFERER = ['Referer' => 'http://localhost'];

function impersonationSessionState(User $admin, ImpersonationMode $mode, ?ImpersonationLog $log = null): array
{
    return [
        'impersonation' => [
            'log_id' => $log?->id ?? 1,
            'impersonator_id' => $admin->id,
            'mode' => $mode->value,
        ],
    ];
}

beforeEach(function () {
    Role::findOrCreate('super-admin');
});

test('a super-admin can start impersonating another user', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $response = $this->actingAs($admin)->postJson("/api/v1/auth/impersonate/{$target->id}", [
        'reason' => 'Investigating a support ticket',
    ], IMPERSONATION_TEST_REFERER);

    $response->assertOk();
    $this->assertAuthenticatedAs($target, 'web');

    $log = ImpersonationLog::first();
    expect($log->impersonator_id)->toBe($admin->id);
    expect($log->target_id)->toBe($target->id);
    expect($log->mode)->toBe(ImpersonationMode::Full);
    expect($log->ended_at)->toBeNull();

    expect(AuditLog::where('event', 'admin.impersonation.started')->exists())->toBeTrue();
});

test('a regular user cannot start impersonation', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)
        ->postJson("/api/v1/auth/impersonate/{$target->id}", ['reason' => 'test'], IMPERSONATION_TEST_REFERER)
        ->assertForbidden();
});

test('an admin cannot impersonate themselves', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson("/api/v1/auth/impersonate/{$admin->id}", ['reason' => 'test'], IMPERSONATION_TEST_REFERER)
        ->assertUnprocessable();
});

test('an account with an unverified email cannot be impersonated', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->unverified()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/auth/impersonate/{$target->id}", ['reason' => 'test'], IMPERSONATION_TEST_REFERER)
        ->assertUnprocessable();
});

test('logging out while impersonating stops impersonation instead of destroying the session', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create();
    $log = ImpersonationLog::create([
        'impersonator_id' => $admin->id,
        'impersonator_name' => $admin->name,
        'impersonator_email' => $admin->email,
        'target_id' => $target->id,
        'target_name' => $target->name,
        'target_email' => $target->email,
        'mode' => ImpersonationMode::Full,
        'reason' => 'test',
        'started_at' => now(),
    ]);

    $response = $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::Full, $log))
        ->postJson('/api/v1/auth/logout', [], IMPERSONATION_TEST_REFERER);

    $response->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');
    expect($log->fresh()->ended_at)->not->toBeNull();
});

test('a reason is required to start impersonating', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/auth/impersonate/{$target->id}", [], IMPERSONATION_TEST_REFERER)
        ->assertUnprocessable();
});

test('cannot start a second impersonation session while one is active', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($admin)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::Full))
        ->postJson("/api/v1/auth/impersonate/{$other->id}", ['reason' => 'second'], IMPERSONATION_TEST_REFERER)
        ->assertUnprocessable();
});

test('stopping impersonation returns to the original admin', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create();
    $log = ImpersonationLog::create([
        'impersonator_id' => $admin->id,
        'impersonator_name' => $admin->name,
        'impersonator_email' => $admin->email,
        'target_id' => $target->id,
        'target_name' => $target->name,
        'target_email' => $target->email,
        'mode' => ImpersonationMode::Full,
        'reason' => 'test',
        'started_at' => now(),
    ]);

    $response = $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::Full, $log))
        ->postJson('/api/v1/auth/impersonate/stop', [], IMPERSONATION_TEST_REFERER);

    $response->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');

    expect($log->fresh()->ended_at)->not->toBeNull();
    expect(AuditLog::where('event', 'admin.impersonation.stopped')->exists())->toBeTrue();
});

test('read-only impersonation blocks mutating requests but allows reads', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::ReadOnly))
        ->getJson('/api/v1/user', IMPERSONATION_TEST_REFERER)
        ->assertOk();

    $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::ReadOnly))
        ->putJson('/api/v1/profile', ['name' => 'Changed'], IMPERSONATION_TEST_REFERER)
        ->assertStatus(403);

    expect($target->fresh()->name)->not->toBe('Changed');
});

test('full impersonation mode allows mutating requests', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::Full))
        ->putJson('/api/v1/profile', ['name' => 'Changed Name', 'email' => $target->email], IMPERSONATION_TEST_REFERER)
        ->assertOk();

    expect($target->fresh()->name)->toBe('Changed Name');
});

test('the stop route still works during a read-only impersonation session', function () {
    $admin = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($target)
        ->withSession(impersonationSessionState($admin, ImpersonationMode::ReadOnly))
        ->postJson('/api/v1/auth/impersonate/stop', [], IMPERSONATION_TEST_REFERER)
        ->assertOk();

    $this->assertAuthenticatedAs($admin, 'web');
});

test('impersonation requires a session, not just a bearer token', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    // No Referer header — Sanctum treats this as a non-stateful, bearer-token
    // style request, so no session is ever attached.
    $this->actingAs($admin)
        ->postJson("/api/v1/auth/impersonate/{$target->id}", ['reason' => 'test'])
        ->assertUnprocessable();
});
