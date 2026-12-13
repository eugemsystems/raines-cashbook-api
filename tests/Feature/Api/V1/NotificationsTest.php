<?php

use App\Models\User;
use App\Notifications\Security\PasswordChanged;
use Carbon\CarbonImmutable;

function notifyPasswordChanged(User $user): void
{
    $user->notify(new PasswordChanged('Chrome on Windows', '127.0.0.1', CarbonImmutable::now()));
}

test('guests cannot access any notifications endpoint', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
    $this->patchJson('/api/v1/notifications/read-all')->assertUnauthorized();
});

test('a user can list their own notifications', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);

    $response = $this->actingAs($user)->getJson('/api/v1/notifications');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.subject'))->toBe('Your password was changed');
    expect($response->json('data.0.type'))->toBe('PasswordChanged');
    expect($response->json('data.0.read_at'))->toBeNull();
});

test('a user only ever sees their own notifications, never another user\'s', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    notifyPasswordChanged($otherUser);

    $response = $this->actingAs($user)->getJson('/api/v1/notifications');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

test('the unread_only filter excludes already-read notifications', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);
    notifyPasswordChanged($user);
    $user->notifications()->first()->markAsRead();

    $response = $this->actingAs($user)->getJson('/api/v1/notifications?unread_only=1');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

test('the unread count reflects only unread notifications', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);
    notifyPasswordChanged($user);
    $user->notifications()->first()->markAsRead();

    $response = $this->actingAs($user)->getJson('/api/v1/notifications/unread-count');

    $response->assertOk()->assertJson(['count' => 1]);
});

test('a user can mark a single notification as read', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);
    $notification = $user->notifications()->first();

    $response = $this->actingAs($user)->patchJson("/api/v1/notifications/{$notification->id}/read");

    $response->assertOk();
    expect($response->json('data.read_at'))->not->toBeNull();
    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('a user cannot mark another user\'s notification as read', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    notifyPasswordChanged($otherUser);
    $notification = $otherUser->notifications()->first();

    $response = $this->actingAs($user)->patchJson("/api/v1/notifications/{$notification->id}/read");

    $response->assertNotFound();
    expect($notification->fresh()->read_at)->toBeNull();
});

test('a user can mark all their notifications as read in one call', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);
    notifyPasswordChanged($user);

    $response = $this->actingAs($user)->patchJson('/api/v1/notifications/read-all');

    $response->assertOk();
    expect($user->unreadNotifications()->count())->toBe(0);
});

test('a user can delete their own notification', function () {
    $user = User::factory()->create();
    notifyPasswordChanged($user);
    $notification = $user->notifications()->first();

    $response = $this->actingAs($user)->deleteJson("/api/v1/notifications/{$notification->id}");

    $response->assertNoContent();
    expect($user->notifications()->count())->toBe(0);
});

test('a user cannot delete another user\'s notification', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    notifyPasswordChanged($otherUser);
    $notification = $otherUser->notifications()->first();

    $response = $this->actingAs($user)->deleteJson("/api/v1/notifications/{$notification->id}");

    $response->assertNotFound();
    expect($otherUser->notifications()->count())->toBe(1);
});
