<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleManager;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the raw /health endpoint is reachable without signing in by default', function () {
    $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok');
});

test('someone with health.settings.manage can turn off the public endpoint', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['health' => ['public_endpoint' => false]])
        ->assertOk();

    expect(Setting::get('health.public_endpoint'))->toBe('0');
});

test('the raw /health endpoint requires a session once public_endpoint is turned off', function () {
    Setting::set('health.public_endpoint', '0');

    $this->getJson('/health')->assertUnauthorized();
    $this->actingAs($this->admin)->getJson('/health')->assertOk();
});

test('only someone with health.dashboard.view can see the detailed check results', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/health')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/health')->assertOk()->assertJsonStructure(['data' => ['ok', 'checks']]);
});

test('the health module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('health', false);

    $this->getJson('/health')->assertNotFound();
    $this->actingAs($this->admin)->getJson('/api/v1/health')->assertNotFound();
});
