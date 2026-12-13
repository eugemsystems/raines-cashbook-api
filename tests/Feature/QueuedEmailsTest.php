<?php

use App\Models\Setting;
use App\Models\User;
use App\Notifications\Auth\QueuedResetPassword;
use App\Notifications\Auth\QueuedVerifyEmail;
use App\Notifications\MagicLinkNotification;
use App\Notifications\Security\AccountStatusChanged;
use App\Providers\SettingsServiceProvider;
use App\UserStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Email is a network round-trip — it must never run inside a web request.
 */
beforeEach(function () {
    // The suite runs on the sync queue; these tests need a real one.
    config(['queue.default' => 'database']);

    $this->sent = [];
    Event::listen(MessageSent::class, function (MessageSent $event): void {
        $this->sent[] = $event->message;
    });
});

function runQueueWorker(): void
{
    test()->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 512])->assertSuccessful();
}

test('every notification that sends email is queued', function () {
    $classes = collect(glob(app_path('Notifications/*.php')))
        ->merge(glob(app_path('Notifications/*/*.php')))
        ->map(fn (string $path): string => 'App\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], substr($path, strlen(app_path()) + 1)))
        ->filter(fn (string $class): bool => class_exists($class) && ! (new ReflectionClass($class))->isAbstract() && method_exists($class, 'toMail'));

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        expect(is_subclass_of($class, ShouldQueue::class))->toBeTrue("{$class} sends email but is not queued.");
    }
});

test('a security notification queues its email but writes the in-app row immediately', function () {
    $user = User::factory()->create();

    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    // The bell doesn't depend on a worker...
    expect(DatabaseNotification::where('notifiable_id', $user->id)->count())->toBe(1);
    // ...while the email is waiting on the queue, not already sent.
    expect(DB::table('jobs')->count())->toBe(1)->and($this->sent)->toBeEmpty();

    runQueueWorker();

    expect(DB::table('jobs')->count())->toBe(0)->and($this->sent)->toHaveCount(1);
});

test('the password reset email is queued, not sent during the request', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    expect(DB::table('jobs')->count())->toBe(1)->and($this->sent)->toBeEmpty();

    runQueueWorker();

    expect($this->sent)->toHaveCount(1);
});

test('the verification email and magic link are queued too', function () {
    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();
    $user->notify(new MagicLinkNotification('https://app.test/magic'));
    $user->sendPasswordResetNotification('token');

    expect(DB::table('jobs')->count())->toBe(3)->and($this->sent)->toBeEmpty();

    runQueueWorker();

    expect($this->sent)->toHaveCount(3);
});

test('the framework email classes are the queued ones', function () {
    expect(new QueuedVerifyEmail)->toBeInstanceOf(ShouldQueue::class)
        ->and(new QueuedResetPassword('t'))->toBeInstanceOf(ShouldQueue::class);
});

test('a running worker uses the mail settings saved after it started', function () {
    $user = User::factory()->create();
    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    // An admin changes the sender while the job is still waiting.
    Setting::set('mail.from_address', 'changed@example.com');
    Setting::set('mail.from_name', 'Changed Sender');

    runQueueWorker();

    expect($this->sent)->toHaveCount(1);
    expect($this->sent[0]->getFrom()[0]->getAddress())->toBe('changed@example.com')
        ->and($this->sent[0]->getFrom()[0]->getName())->toBe('Changed Sender');
});

test('clearing a saved mail setting puts the env value back for a running worker', function () {
    $original = config('mail.from.address');
    Setting::set('mail.from_address', 'temporary@example.com');
    $user = User::factory()->create();
    (new SettingsServiceProvider(app()))->boot();
    expect(config('mail.from.address'))->toBe('temporary@example.com');

    Setting::set('mail.from_address', null);
    $user->notify(new AccountStatusChanged(UserStatus::Blocked));
    runQueueWorker();

    expect($this->sent[0]->getFrom()[0]->getAddress())->toBe($original);
});
