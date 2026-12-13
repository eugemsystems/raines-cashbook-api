<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->putJson('/api/v1/profile', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '555-0100',
        'job_title' => 'Engineer',
        'bio' => 'Building things.',
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.name', 'Test User');
    $response->assertJsonPath('data.phone', '555-0100');

    $user->refresh();
    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->phone)->toBe('555-0100');
    expect($user->job_title)->toBe('Engineer');
    expect($user->bio)->toBe('Building things.');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/v1/profile', [
        'name' => 'Test User',
        'email' => $user->email,
    ])->assertOk();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('a guest cannot update a profile', function () {
    $this->putJson('/api/v1/profile', ['name' => 'Nope', 'email' => 'nope@example.com'])
        ->assertUnauthorized();
});

test('another users email cannot be reused', function () {
    $existing = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/v1/profile', [
        'name' => $user->name,
        'email' => $existing->email,
    ])->assertUnprocessable();
});

test('an avatar can be uploaded', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('avatar.png'),
    ]);

    $response->assertOk();
    expect($user->refresh()->avatar_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->avatar_path);
});

test('uploading a new avatar removes the previous one', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('first.png'),
    ]);
    $firstPath = $user->refresh()->avatar_path;

    $this->actingAs($user)->post('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('second.png'),
    ]);

    Storage::disk('public')->assertMissing($firstPath);
});

test('an avatar can be removed', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('avatar.png'),
    ]);
    $path = $user->refresh()->avatar_path;

    $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertOk();

    expect($user->refresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('a non-image avatar upload is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->create('avatar.pdf', 10),
    ])->assertUnprocessable();
});
