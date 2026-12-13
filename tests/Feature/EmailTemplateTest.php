<?php

use App\Models\Setting;
use App\Models\User;
use App\Notifications\Security\PasswordChanged;
use Carbon\CarbonImmutable;

function renderedPasswordChangedEmail(): string
{
    $user = User::factory()->create();
    $mail = (new PasswordChanged('Chrome on Windows', '203.0.113.9', CarbonImmutable::now()))->toMail($user);

    return (string) $mail->render();
}

test('emails show the logo uploaded in the branding settings, as an absolute url', function () {
    config(['app.url' => 'https://kit.example.com']);
    Setting::set('branding.logo_path', 'branding/logo.png');

    $html = renderedPasswordChangedEmail();

    expect($html)
        ->toContain('class="logo"')
        ->toContain('branding/logo.png')
        ->toMatch('#src="https?://[^"]*branding/logo\.png"#');
});

test('emails fall back to the app name wordmark when no logo is uploaded', function () {
    config(['app.name' => 'Acme Kit']);

    $html = renderedPasswordChangedEmail();

    expect($html)
        ->not->toContain('class="logo"')
        ->toContain('class="wordmark"')
        ->toContain('Acme Kit');
});

test('emails use the custom branded theme rather than the framework default', function () {
    $html = renderedPasswordChangedEmail();

    expect($html)->toContain('#4f46e5')->toContain('border-radius');
});
