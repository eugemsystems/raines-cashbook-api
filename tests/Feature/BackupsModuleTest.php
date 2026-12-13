<?php

use App\Models\User;
use App\Services\ModuleManager;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the backups module is enabled by default', function () {
    expect(app(ModuleManager::class)->isEnabled('backups'))->toBeTrue();
});

test('only someone with backups.dashboard.view can see backup history', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/backups')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/backups')
        ->assertOk()
        ->assertJsonStructure(['data' => ['disk', 'healthy', 'backups']]);
});

test('only someone with backups.settings.manage can trigger a manual backup', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->postJson('/api/v1/backups/run')->assertForbidden();
});

test('the backups module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('backups', false);

    $this->actingAs($this->admin)->getJson('/api/v1/backups')->assertNotFound();
    $this->actingAs($this->admin)->postJson('/api/v1/backups/run')->assertNotFound();
});
