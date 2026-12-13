<?php

use App\Enums\BusinessRole;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use App\Services\Businesses\BusinessInvitationService;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/** There is no public sign-up: an account is created only to accept a team invitation. Returns the invitation token. */
function rgInvite(string $email = 'test@example.com'): string
{
    test()->seed(BusinessTaxonomySeeder::class);
    Notification::fake();
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Acme']);
    app(BusinessInvitationService::class)->invite($business, $owner, $email, BusinessRole::from(BusinessRole::EMPLOYEE));

    $token = null;
    Notification::assertSentOnDemand(BusinessInvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    return $token;
}

function rgBody(string $token, array $over = []): array
{
    return array_merge([
        'name' => 'Test User', 'email' => 'test@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        'invitation_token' => $token,
    ], $over);
}

test('a stateful request registers and authenticates via session', function () {
    $token = rgInvite();
    Event::fake([Registered::class]);

    $response = $this->postJson('/api/v1/auth/register', rgBody($token), ['Referer' => 'http://localhost']);

    $response->assertOk();
    $response->assertJsonPath('data.email', 'test@example.com');
    $response->assertJsonMissingPath('token');

    $user = User::firstWhere('email', 'test@example.com');
    $this->assertAuthenticatedAs($user, 'web');
    expect($user->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Registered::class, fn ($event) => $event->user->is($user));
});

test('a non-frontend request registers and receives a bearer token', function () {
    $response = $this->postJson('/api/v1/auth/register', rgBody(rgInvite()));

    $response->assertOk();
    $response->assertJsonStructure(['token']);
    $this->assertGuest('web');
});

test('nobody can register without an invitation', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Test User', 'email' => 'test@example.com', 'password' => 'password', 'password_confirmation' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('invitation_token');

    $this->postJson('/api/v1/auth/register', rgBody('not-a-real-token'))->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(User::firstWhere('email', 'test@example.com'))->toBeNull();
});

test('an invitation only works for the email address it was sent to', function () {
    $token = rgInvite();

    $this->postJson('/api/v1/auth/register', rgBody($token, ['email' => 'someone-else@example.com']))->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(User::firstWhere('email', 'someone-else@example.com'))->toBeNull();
});

test('the email is lowercased before the account is created', function () {
    $this->postJson('/api/v1/auth/register', rgBody(rgInvite(), ['email' => 'TEST@EXAMPLE.COM']))->assertOk();

    expect(User::firstWhere('email', 'test@example.com'))->not->toBeNull();
});

test('mismatched password confirmation is rejected', function () {
    $response = $this->postJson('/api/v1/auth/register', rgBody(rgInvite(), ['password_confirmation' => 'not-the-same']));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('password');
    expect(User::firstWhere('email', 'test@example.com'))->toBeNull();
});

test('an existing account cannot be registered again', function () {
    $token = rgInvite();
    User::factory()->create(['email' => 'test@example.com']);

    $this->postJson('/api/v1/auth/register', rgBody($token))->assertUnprocessable()->assertJsonValidationErrors('email');
});

test('registration attempts are rate limited', function () {
    RateLimiter::increment(md5('register'.'127.0.0.1'), amount: 5);

    $this->postJson('/api/v1/auth/register', rgBody('x'))->assertTooManyRequests();
});

test('registration is rejected when reCAPTCHA is configured and no token is sent', function () {
    $token = rgInvite();
    config(['services.recaptcha.secret_key' => 'test-secret']);

    $this->postJson('/api/v1/auth/register', rgBody($token))->assertUnprocessable();

    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});
