<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Storage;

test('notification emails show the uploaded logo instead of the Laravel default', function () {
    Storage::fake('public');
    $path = 'branding/logo.png';
    Storage::disk('public')->put($path, 'fake-image-content');
    Setting::set('branding.logo_path', $path);

    $user = User::factory()->create();
    $html = (string) (new ResetPassword('test-token'))->toMail($user)->render();

    expect($html)->not->toContain('laravel.com/img/notification-logo');
    expect($html)->toContain(Storage::disk('public')->url($path));
});

test('notification emails fall back to plain text when no logo is uploaded', function () {
    $user = User::factory()->create();
    $html = (string) (new ResetPassword('test-token'))->toMail($user)->render();

    expect($html)->not->toContain('laravel.com/img/notification-logo');
    expect($html)->not->toContain('<img');
});
