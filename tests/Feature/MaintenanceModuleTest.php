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

afterEach(function () {
    // Never leave a test process (or a later test in it) stuck down.
    if (app()->isDownForMaintenance()) {
        $this->artisan('up');
    }
});

test('only someone with maintenance.status.toggle can see or flip the switch', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/maintenance')->assertForbidden();
    $this->actingAs($level1)->postJson('/api/v1/maintenance/down')->assertForbidden();
});

test('an admin can put the site into maintenance and bring it back up', function () {
    Setting::set('maintenance.message', 'Upgrading the database.');
    Setting::set('maintenance.eta', '30 minutes');

    expect(app()->isDownForMaintenance())->toBeFalse();

    $this->actingAs($this->admin)->postJson('/api/v1/maintenance/down')
        ->assertOk()
        ->assertJsonPath('data.active', true);

    expect(app()->isDownForMaintenance())->toBeTrue();

    $this->actingAs($this->admin)->getJson('/api/v1/maintenance')
        ->assertOk()
        ->assertJsonPath('data.active', true)
        ->assertJsonPath('data.message', 'Upgrading the database.')
        ->assertJsonPath('data.eta', '30 minutes');

    $this->actingAs($this->admin)->postJson('/api/v1/maintenance/up')
        ->assertOk()
        ->assertJsonPath('data.active', false);

    expect(app()->isDownForMaintenance())->toBeFalse();
});

test('the maintenance module\'s own toggle stays reachable while the site is down', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/maintenance/down')->assertOk();

    $this->actingAs($this->admin)->getJson('/api/v1/maintenance')->assertOk();
    $this->actingAs($this->admin)->postJson('/api/v1/maintenance/up')->assertOk();
});

test('an unrelated route is blocked while the site is down', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/maintenance/down')->assertOk();

    $this->actingAs($this->admin)->getJson('/api/v1/settings/system')->assertStatus(503);
});

test('the maintenance module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('maintenance', false);

    $this->actingAs($this->admin)->getJson('/api/v1/maintenance')->assertNotFound();
});
