<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Role::findOrCreate('super-admin');
    Role::findOrCreate('level1');
});

test('level1 is an ordinary role: no settings access until a settings permission is granted', function () {
    $admin = User::factory()->create();
    $admin->assignRole('level1');

    $this->actingAs($admin)->getJson('/api/v1/settings/system')->assertForbidden();

    Role::findByName('level1', 'web')->givePermissionTo(Permission::findOrCreate('core.mail.manage', 'web'));

    $this->actingAs($admin->fresh())->getJson('/api/v1/settings/system')->assertOk();
});

test('a setting round-trips through encryption', function () {
    Setting::set('mail.password', 'super-secret');

    expect(Setting::get('mail.password'))->toBe('super-secret');

    // ->value() reads the raw column, bypassing Eloquent's cast — the model
    // itself is the only thing that should ever see the plaintext.
    $raw = Setting::query()->where('key', 'mail.password')->first()->getRawOriginal('value');
    expect($raw)->not->toBe('super-secret');
});

test('public settings are readable without authentication', function () {
    $this->getJson('/api/v1/settings/public')
        ->assertOk()
        ->assertJsonStructure(['data' => ['logo_url', 'recaptcha_site_key']]);
});

test('a regular user cannot view system settings', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/settings/system')->assertForbidden();
});

test('a guest cannot view system settings', function () {
    $this->getJson('/api/v1/settings/system')->assertUnauthorized();
});

test('a super-admin can view system settings grouped by category', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->getJson('/api/v1/settings/system');

    $response->assertOk();
    expect($response->json('data'))->toHaveKeys(['branding', 'mail', 'google', 'github', 'recaptcha']);
});

test('a secret value never comes back once saved', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    Setting::set('mail.password', 'super-secret');

    $response = $this->actingAs($admin)->getJson('/api/v1/settings/system');

    $response->assertOk();
    $mailSettings = $response->json('data.mail');
    expect($mailSettings['mail.password']['value'])->toBeNull();
    expect($mailSettings['mail.password']['has_value'])->toBeTrue();
});

test('a super-admin can update non-secret settings', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => 'smtp.example.com']])
        ->assertOk();

    expect(Setting::get('mail.host'))->toBe('smtp.example.com');
});

test('updating a setting is audit-logged with before/after values', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => 'smtp.example.com']])
        ->assertOk();

    $entry = AuditLog::where('event', 'admin.settings.updated')->first();

    expect($entry)->not->toBeNull();
    expect($entry->causer_id)->toBe($admin->id);
    expect($entry->properties['key'])->toBe('mail.host');
    expect($entry->properties['to'])->toBe('smtp.example.com');
});

test('updating a secret setting never logs its actual value', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['password' => 'super-secret']])
        ->assertOk();

    $entry = AuditLog::where('event', 'admin.settings.updated')->first();

    expect($entry->properties['to'])->not->toBe('super-secret');
    expect(json_encode($entry->properties))->not->toContain('super-secret');
});

test('an unchanged value is not audit-logged', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    Setting::set('mail.host', 'smtp.example.com');

    $this->actingAs($admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => 'smtp.example.com']])
        ->assertOk();

    expect(AuditLog::where('event', 'admin.settings.updated')->exists())->toBeFalse();
});

test('a blank value clears an existing plain setting', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    Setting::set('mail.host', 'smtp.example.com');

    $this->actingAs($admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => '']])
        ->assertOk();

    expect(Setting::get('mail.host'))->toBeNull();
});

test('a regular user cannot update system settings', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => 'smtp.example.com']])
        ->assertForbidden();

    expect(Setting::get('mail.host'))->toBeNull();
});

test('a super-admin can upload a logo', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->post('/api/v1/settings/system/logo', [
        'logo' => UploadedFile::fake()->image('logo.png'),
    ]);

    $response->assertOk();
    expect(Setting::get('branding.logo_path'))->not->toBeNull();
    Storage::disk('public')->assertExists(Setting::get('branding.logo_path'));
});

test('uploading a new logo removes the previous one', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->post('/api/v1/settings/system/logo', [
        'logo' => UploadedFile::fake()->image('first.png'),
    ]);
    $firstPath = Setting::get('branding.logo_path');

    $this->actingAs($admin)->post('/api/v1/settings/system/logo', [
        'logo' => UploadedFile::fake()->image('second.png'),
    ]);

    Storage::disk('public')->assertMissing($firstPath);
});

test('a super-admin can reset the logo', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->post('/api/v1/settings/system/logo', [
        'logo' => UploadedFile::fake()->image('logo.png'),
    ]);
    $path = Setting::get('branding.logo_path');

    $this->actingAs($admin)->deleteJson('/api/v1/settings/system/logo')->assertOk();

    expect(Setting::get('branding.logo_path'))->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('a non-image upload is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->post('/api/v1/settings/system/logo', [
        'logo' => UploadedFile::fake()->create('logo.pdf', 10),
    ])->assertUnprocessable();
});

test('a super-admin can upload and reset a dark-mode logo', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->post('/api/v1/settings/system/logo-dark', [
        'logo' => UploadedFile::fake()->image('logo-dark.png'),
    ])->assertOk();

    $path = Setting::get('branding.logo_dark_path');
    expect($path)->not->toBeNull();
    Storage::disk('public')->assertExists($path);

    $this->actingAs($admin)->deleteJson('/api/v1/settings/system/logo-dark')->assertOk();

    expect(Setting::get('branding.logo_dark_path'))->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('a super-admin can upload and reset a favicon', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->post('/api/v1/settings/system/favicon', [
        'favicon' => UploadedFile::fake()->image('favicon.png'),
    ])->assertOk();

    $path = Setting::get('branding.favicon_path');
    expect($path)->not->toBeNull();
    Storage::disk('public')->assertExists($path);

    $this->actingAs($admin)->deleteJson('/api/v1/settings/system/favicon')->assertOk();

    expect(Setting::get('branding.favicon_path'))->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('public settings expose the dark logo and favicon urls', function () {
    $this->getJson('/api/v1/settings/public')
        ->assertOk()
        ->assertJsonStructure(['data' => ['app_name', 'logo_url', 'logo_dark_url', 'favicon_url', 'recaptcha_site_key']]);
});

test('a super-admin can view and update per-role layout defaults', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->getJson('/api/v1/settings/system/layouts')
        ->assertOk()
        ->assertJson(['data' => ['super-admin' => 'sideblock', 'level1' => 'sideblock']]);

    $this->actingAs($admin)->putJson('/api/v1/settings/system/layouts', [
        'layouts' => ['level1' => 'main-layout'],
    ])->assertOk();

    expect(Setting::get('layout.role.level1'))->toBe('main-layout');
});

test('an invalid layout value is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->putJson('/api/v1/settings/system/layouts', [
        'layouts' => ['level1' => 'not-a-real-layout'],
    ])->assertUnprocessable();
});

test("a user's default layout follows their role's configured default", function () {
    $user = User::factory()->create();
    $user->assignRole('level1');
    Setting::set('layout.role.level1', 'main-layout');

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertInertia(fn ($page) => $page->where('defaultLayout', 'main-layout'));
});

test('a reCAPTCHA key set only in .env still reaches the sign-in pages, so they can send the token the API asks for', function () {
    config(['services.recaptcha.site_key' => 'env-site-key', 'services.recaptcha.secret_key' => 'env-secret']);

    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.recaptcha_site_key', 'env-site-key');
    $this->get('/login')->assertInertia(fn ($page) => $page->where('recaptchaSiteKey', 'env-site-key'));
});
