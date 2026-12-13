<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Each settings page has its own permission — a role trusted with the mail
 * settings must not be able to touch branding, and so on.
 */
const SETTINGS_SESSION = ['auth.password_confirmed_at' => 1_900_000_000];

function userWithSettingsPermissions(string ...$permissions): User
{
    $role = Role::create(['name' => 'delegate-'.uniqid(), 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('there is one permission per settings page and no blanket one', function () {
    $names = collect(config('permissions.groups.Settings'))->keys();

    expect($names->all())->toEqualCanonicalizing([
        'core.branding.manage', 'core.mail.manage', 'core.sign_in.manage', 'core.compliance.manage',
        'core.security_policy.manage', 'core.communications.manage', 'core.modules.manage',
        'core.tables.manage', 'core.appearance.manage', 'core.site_scripts.manage',
    ])->and($names)->not->toContain('core.settings.manage');
});

test('someone with only mail.manage sees and can change only the mail group', function () {
    $mailAdmin = userWithSettingsPermissions('core.mail.manage');

    $groups = $this->actingAs($mailAdmin)->getJson('/api/v1/settings/system')->assertOk()->json('data');
    expect(array_keys($groups))->toBe(['mail']);

    $this->actingAs($mailAdmin)->putJson('/api/v1/settings/system', ['mail' => ['host' => 'smtp.delegate.example']])->assertOk();
    expect(Setting::get('mail.host'))->toBe('smtp.delegate.example');

    $this->actingAs($mailAdmin)->putJson('/api/v1/settings/system', ['compliance' => ['deletion_grace_period_days' => 3]])->assertForbidden();
    expect(Setting::get('compliance.deletion_grace_period_days'))->toBeNull();
});

test('a request that mixes an allowed and a forbidden group changes nothing', function () {
    $mailAdmin = userWithSettingsPermissions('core.mail.manage');

    $this->actingAs($mailAdmin)->putJson('/api/v1/settings/system', [
        'mail' => ['host' => 'smtp.partial.example'],
        'services' => ['google' => ['client_id' => 'sneaky']],
    ])->assertForbidden();

    expect(Setting::get('mail.host'))->toBeNull()->and(Setting::get('services.google.client_id'))->toBeNull();
});

test('each group is guarded by its own permission', function (string $permission, array $payload, string $key) {
    $allowed = userWithSettingsPermissions($permission);
    // Someone holding a different settings permission — never this group's own.
    $other = userWithSettingsPermissions($permission === 'core.mail.manage' ? 'core.tables.manage' : 'core.mail.manage');

    $this->actingAs($other)->putJson('/api/v1/settings/system', $payload)->assertForbidden();
    expect(Setting::get($key))->toBeNull();

    $this->actingAs($allowed)->putJson('/api/v1/settings/system', $payload)->assertOk();
    expect(Setting::get($key))->not->toBeNull();
})->with([
    'sign-in' => ['core.sign_in.manage', ['services' => ['recaptcha' => ['site_key' => 'abc']]], 'services.recaptcha.site_key'],
    'compliance' => ['core.compliance.manage', ['compliance' => ['deletion_grace_period_days' => 9]], 'compliance.deletion_grace_period_days'],
    'security policy' => ['core.security_policy.manage', ['security' => ['max_concurrent_sessions' => 3]], 'security.max_concurrent_sessions'],
    'communications' => ['core.communications.manage', ['communications' => ['slack_webhook_url' => 'https://hooks.slack.test/x']], 'communications.slack_webhook_url'],
    'mail' => ['core.mail.manage', ['mail' => ['from_name' => 'Delegate']], 'mail.from_name'],
    'tables' => ['core.tables.manage', ['tables' => ['default_page_size' => '50']], 'tables.default_page_size'],
    'todos' => ['todos.settings.manage', ['todos' => ['assignable_roles' => 'ops']], 'todos.assignable_roles'],
]);

test('only branding.manage can upload or remove the logo', function () {
    Storage::fake('public');
    $mailAdmin = userWithSettingsPermissions('core.mail.manage');
    $brandingAdmin = userWithSettingsPermissions('core.branding.manage');

    $this->actingAs($mailAdmin)->post('/api/v1/settings/system/logo', ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
    $this->actingAs($mailAdmin)->deleteJson('/api/v1/settings/system/favicon')->assertForbidden();
    expect(Setting::get('branding.logo_path'))->toBeNull();

    $this->actingAs($brandingAdmin)->post('/api/v1/settings/system/logo', ['logo' => UploadedFile::fake()->image('logo.png')])->assertOk();
    expect(Setting::get('branding.logo_path'))->not->toBeNull();
});

test('only modules.manage can toggle modules', function () {
    $this->actingAs(userWithSettingsPermissions('core.mail.manage'))->getJson('/api/v1/settings/system/modules')->assertForbidden();
    $this->actingAs(userWithSettingsPermissions('core.modules.manage'))->getJson('/api/v1/settings/system/modules')->assertOk();
});

test('only appearance.manage can set the default layout per role', function () {
    $this->actingAs(userWithSettingsPermissions('core.mail.manage'))->getJson('/api/v1/settings/system/layouts')->assertForbidden();
    $this->actingAs(userWithSettingsPermissions('core.appearance.manage'))->getJson('/api/v1/settings/system/layouts')->assertOk();
});

test('the email test is open to mail.manage or communications.manage, relays to communications.manage only', function () {
    Http::fake();
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');
    $mail = userWithSettingsPermissions('core.mail.manage');
    $comms = userWithSettingsPermissions('core.communications.manage');
    $branding = userWithSettingsPermissions('core.branding.manage');

    $this->actingAs($mail)->postJson('/api/v1/settings/system/communications/email/test')->assertOk();
    $this->actingAs($comms)->postJson('/api/v1/settings/system/communications/email/test')->assertOk();
    $this->actingAs($branding)->postJson('/api/v1/settings/system/communications/email/test')->assertForbidden();

    $this->actingAs($mail)->postJson('/api/v1/settings/system/communications/slack/test')->assertForbidden();
    $this->actingAs($comms)->postJson('/api/v1/settings/system/communications/slack/test')->assertOk();
});

test('each settings page is reachable only with its own permission', function (string $path, string $permission) {
    $allowed = userWithSettingsPermissions($permission);
    $mailOnly = userWithSettingsPermissions($permission === 'core.mail.manage' ? 'core.tables.manage' : 'core.mail.manage');

    $this->actingAs($allowed)->withSession(SETTINGS_SESSION)->get($path)->assertOk();
    $this->actingAs($mailOnly)->withSession(SETTINGS_SESSION)->get($path)->assertForbidden();
})->with([
    ['/settings/branding', 'core.branding.manage'],
    ['/settings/mail', 'core.mail.manage'],
    ['/settings/sign-in', 'core.sign_in.manage'],
    ['/settings/compliance', 'core.compliance.manage'],
    ['/settings/security-policy', 'core.security_policy.manage'],
    ['/settings/communications', 'core.communications.manage'],
    ['/settings/modules', 'core.modules.manage'],
    ['/settings/tables', 'core.tables.manage'],
    ['/settings/api-docs', 'core.communications.manage'],
    ['/settings/todo-assignment', 'todos.settings.manage'],
]);

test('the System entry lands on the first page the person is allowed into', function () {
    $this->actingAs(userWithSettingsPermissions('core.compliance.manage', 'core.tables.manage'))
        ->withSession(SETTINGS_SESSION)->get('/settings/system')->assertRedirect('/settings/compliance');

    $this->actingAs(userWithSettingsPermissions('core.mail.manage'))
        ->withSession(SETTINGS_SESSION)->get('/settings/system')->assertRedirect('/settings/mail');

    $this->actingAs(User::factory()->create())->withSession(SETTINGS_SESSION)->get('/settings/system')->assertForbidden();
});

test('the current-user resource only flags settings access when a settings permission is held', function () {
    $this->actingAs(userWithSettingsPermissions('core.mail.manage'))->getJson('/api/v1/user')->assertJsonPath('data.can_manage_settings', true);
    $this->actingAs(User::factory()->create())->getJson('/api/v1/user')->assertJsonPath('data.can_manage_settings', false);
});

test('a super-admin can still do everything', function () {
    $admin = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('s')]);
    $admin->assignRole('super-admin');

    expect(array_keys($this->actingAs($admin)->getJson('/api/v1/settings/system')->json('data')))
        ->toContain('branding', 'mail', 'google', 'github', 'recaptcha', 'compliance', 'security', 'communications', 'tables');
});

test('the migration gives everyone who held the old permission all the new ones', function () {
    Role::create(['name' => 'legacy-settings', 'guard_name' => 'web']);
    $old = Permission::findOrCreate('core.settings.manage', 'web');
    Role::findByName('legacy-settings', 'web')->givePermissionTo($old);
    $direct = User::factory()->create();
    $direct->givePermissionTo($old);

    (require database_path('migrations/2026_09_20_082644_split_settings_permission_into_per_page_permissions.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Permission::where('name', 'core.settings.manage')->exists())->toBeFalse()
        ->and(Role::findByName('legacy-settings', 'web')->hasPermissionTo('core.mail.manage'))->toBeTrue()
        ->and(Role::findByName('legacy-settings', 'web')->hasPermissionTo('core.branding.manage'))->toBeTrue()
        ->and($direct->fresh()->hasPermissionTo('core.tables.manage'))->toBeTrue();
});
