<?php

use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\LogViewerService;
use App\Services\ModuleManager;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');

    // A throwaway log directory — the real one must never be touched by a
    // test that clears logs.
    $this->logDir = storage_path('framework/testing/logs-'.uniqid());
    File::ensureDirectoryExists($this->logDir);
    $this->app->instance(LogViewerService::class, new LogViewerService($this->logDir));
});

afterEach(function () {
    File::deleteDirectory($this->logDir);
});

test('the monitoring module is enabled by default', function () {
    expect(app(ModuleManager::class)->isEnabled('monitoring'))->toBeTrue();
});

test('only someone with monitoring.dashboard.view can see monitoring status', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/monitoring')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/monitoring')
        ->assertOk()
        ->assertJsonStructure(['data' => ['pulse_enabled', 'error_tracking_enabled', 'error_tracking_provider', 'recent_exceptions']]);
});

test('the monitoring module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('monitoring', false);

    $this->actingAs($this->admin)->getJson('/api/v1/monitoring')->assertNotFound();
});

test('turning off pulse in settings is reflected in the status endpoint', function () {
    Setting::set('monitoring.pulse_enabled', '0');

    // The setting is applied when the app boots; re-run that step (a database that already has its tables, such as Postgres, boots with the stored value).
    $provider = app()->getProvider(AppServiceProvider::class);
    (new ReflectionMethod($provider, 'configurePulse'))->invoke($provider);

    $this->actingAs($this->admin)->getJson('/api/v1/monitoring')->assertJsonPath('data.pulse_enabled', false);
});

test('turning on error tracking with a provider is reflected in the status endpoint', function () {
    Setting::set('monitoring.error_tracking_enabled', '1');
    Setting::set('monitoring.error_tracking_provider', 'sentry');
    Setting::set('monitoring.sentry_dsn', 'https://example.test/1');

    $this->actingAs($this->admin)->getJson('/api/v1/monitoring')
        ->assertJsonPath('data.error_tracking_enabled', true)
        ->assertJsonPath('data.error_tracking_provider', 'sentry')
        ->assertJsonPath('data.sentry_configured', true);
});

test('only someone with monitoring.dashboard.view can read the log', function () {
    file_put_contents($this->logDir.'/laravel.log', "[2026-01-01 00:00:00] local.ERROR: Boom\n");

    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/monitoring/logs')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/monitoring/logs')->assertOk()->assertJsonCount(1, 'data');
});

test('searching the log narrows to entries containing the term', function () {
    file_put_contents($this->logDir.'/laravel.log', implode('', [
        "[2026-01-01 00:00:00] local.ERROR: App\\Foo failed\n",
        "[2026-01-01 00:00:01] local.INFO: unrelated line\n",
        "[2026-01-01 00:00:02] local.ERROR: App\\Foo failed again\n",
    ]));

    $response = $this->actingAs($this->admin)->getJson('/api/v1/monitoring/logs?search=App%5CFoo')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0'))->toContain('App\\Foo failed again');
});

test('searching by a fully-qualified exception class matches its JSON-escaped form in the log', function () {
    // Monolog JSON-encodes the exception context, so a "Foo\Bar" class name
    // appears in the log file doubled ("Foo\\Bar") — exactly what Pulse
    // hands back as the recorded exception's class name.
    file_put_contents($this->logDir.'/laravel.log', '[2026-01-01 00:00:00] local.ERROR: Boom {"exception":"[object] (App\\\\Services\\\\Thing(code: 0): oops)"}'."\n");

    $response = $this->actingAs($this->admin)->getJson('/api/v1/monitoring/logs?search='.urlencode('App\Services\Thing'))->assertOk();

    expect($response->json('data'))->toHaveCount(1);
});

test('only someone with monitoring.settings.manage can clear the logs', function () {
    file_put_contents($this->logDir.'/laravel.log', "[2026-01-01 00:00:00] local.ERROR: Boom\n");

    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->postJson('/api/v1/monitoring/logs/clear')->assertForbidden();

    $this->actingAs($this->admin)->postJson('/api/v1/monitoring/logs/clear')->assertOk();

    expect(trim(file_get_contents($this->logDir.'/laravel.log')))->toBe('');
});
