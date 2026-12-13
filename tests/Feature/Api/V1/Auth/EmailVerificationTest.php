<?php

use App\Models\User;
use App\Notifications\Auth\QueuedVerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('sends verification notification', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/verification-notification')
        ->assertOk()
        ->assertExactJson(['sent' => true]);

    Notification::assertSentTo($user, QueuedVerifyEmail::class);
});

test('does not send verification notification if email is already verified', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/verification-notification')
        ->assertOk()
        ->assertExactJson(['sent' => false]);

    Notification::assertNothingSent();
});

test('the notification links to the new api endpoint, not the old fortify route', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();

    Notification::assertSentTo($user, QueuedVerifyEmail::class, function (QueuedVerifyEmail $notification) use ($user) {
        $mail = $notification->toMail($user);

        return str_contains($mail->actionUrl, '/api/v1/auth/email/verify/');
    });
});

test('email can be verified', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'v1.auth.email.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect('/dashboard?verified=1');
});

test('email verification returns json for a json request', function () {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'v1.auth.email.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)
        ->getJson($verificationUrl)
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);
});

test('email is not verified with an invalid hash', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'v1.auth.email.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl)->assertForbidden();

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('email is not verified with an invalid user id', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'v1.auth.email.verify',
        now()->addMinutes(60),
        ['id' => 123, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)->assertForbidden();

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('an already verified user visiting the link again is not re-verified', function () {
    $user = User::factory()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'v1.auth.email.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect('/dashboard?verified=1');

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('the emailed link works without being signed in and lands on the customer sign-in page', function () {
    config(['platform.client_url' => 'https://books.example.test']);
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('v1.auth.email.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->get($url)->assertRedirect('https://books.example.test/login?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('someone signed in as another person cannot use the link', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('v1.auth.email.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a tampered signature is rejected', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/api/v1/auth/email/verify/'.$user->id.'/'.sha1($user->email).'?expires=9999999999&signature=invalid')
        ->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
