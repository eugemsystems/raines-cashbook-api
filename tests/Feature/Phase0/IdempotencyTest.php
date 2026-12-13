<?php

use App\Http\Middleware\EnsureIdempotency;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->calls = 0;
    $counter = function () {
        $this->calls++;

        return response()->json(['n' => $this->calls], 201);
    };

    Route::middleware(['api', 'idempotent'])->post('/__test/idempotent', fn () => $counter())->name('test.idempotent');
    Route::middleware(['api', 'idempotent'])->get('/__test/idempotent-get', fn () => $counter());
    Route::middleware(['api', 'idempotent'])->post('/__test/idempotent-500', function () {
        $this->calls++;

        return response()->json(['err' => true], 500);
    });
});

it('passes straight through without the header', function () {
    $this->postJson('/__test/idempotent', ['a' => 1])->assertStatus(201);
    $this->postJson('/__test/idempotent', ['a' => 1])->assertStatus(201);

    expect($this->calls)->toBe(2);
});

it('replays the stored response and does the work once', function () {
    $headers = [EnsureIdempotency::HEADER => 'key-12345678'];

    $first = $this->postJson('/__test/idempotent', ['a' => 1], $headers)->assertStatus(201)->assertJson(['n' => 1]);
    $second = $this->postJson('/__test/idempotent', ['a' => 1], $headers)->assertStatus(201)->assertJson(['n' => 1]);

    expect($this->calls)->toBe(1)
        ->and($first->headers->get('Idempotency-Replayed'))->toBeNull()
        ->and($second->headers->get('Idempotency-Replayed'))->toBe('true');
});

it('rejects the same key reused with a different body', function () {
    $headers = [EnsureIdempotency::HEADER => 'key-12345678'];

    $this->postJson('/__test/idempotent', ['a' => 1], $headers)->assertStatus(201);
    $this->postJson('/__test/idempotent', ['a' => 2], $headers)->assertStatus(422)->assertJson(['code' => 'idempotency_key_reused']);

    expect($this->calls)->toBe(1);
});

it('treats different keys as different requests', function () {
    $this->postJson('/__test/idempotent', ['a' => 1], [EnsureIdempotency::HEADER => 'key-aaaaaaaa'])->assertJson(['n' => 1]);
    $this->postJson('/__test/idempotent', ['a' => 1], [EnsureIdempotency::HEADER => 'key-bbbbbbbb'])->assertJson(['n' => 2]);
});

it('scopes keys per user so one person cannot replay another\'s response', function () {
    $headers = [EnsureIdempotency::HEADER => 'shared-key-1'];
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $this->actingAs($alice, 'sanctum')->postJson('/__test/idempotent', ['a' => 1], $headers)->assertJson(['n' => 1]);
    $this->actingAs($bob, 'sanctum')->postJson('/__test/idempotent', ['a' => 1], $headers)->assertJson(['n' => 2]);
    $this->actingAs($alice, 'sanctum')->postJson('/__test/idempotent', ['a' => 1], $headers)->assertJson(['n' => 1]);

    expect($this->calls)->toBe(2);
});

it('does not cache server errors, so a retry can succeed', function () {
    $headers = [EnsureIdempotency::HEADER => 'key-12345678'];

    $this->postJson('/__test/idempotent-500', [], $headers)->assertStatus(500);
    $this->postJson('/__test/idempotent-500', [], $headers)->assertStatus(500);

    expect($this->calls)->toBe(2);
});

it('rejects a malformed key', function (string $key) {
    $this->postJson('/__test/idempotent', [], [EnsureIdempotency::HEADER => $key])
        ->assertStatus(400)->assertJson(['code' => 'invalid_idempotency_key']);
})->with(['too short' => ['abc'], 'bad chars' => ['bad key with spaces!'], 'too long' => [str_repeat('a', 129)]]);

it('never touches GET requests', function () {
    $headers = [EnsureIdempotency::HEADER => 'key-12345678'];

    $this->getJson('/__test/idempotent-get', $headers)->assertJson(['n' => 1]);
    $this->getJson('/__test/idempotent-get', $headers)->assertJson(['n' => 2]);
});
