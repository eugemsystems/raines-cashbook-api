<?php

use App\Models\User;
use App\Services\ModuleManager;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the queue-monitoring module is enabled by default', function () {
    expect(app(ModuleManager::class)->isEnabled('queue-monitoring'))->toBeTrue();
});

test('only someone with queue-monitoring.dashboard.view can see queue status', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/queues')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/queues')
        ->assertOk()
        ->assertJsonStructure(['data' => ['pulse_enabled', 'throughput', 'failed_jobs']]);
});

test('the status endpoint says Pulse is off when the monitoring module is disabled', function () {
    app(ModuleManager::class)->setEnabled('monitoring', false);

    $this->actingAs($this->admin)->getJson('/api/v1/queues')
        ->assertOk()
        ->assertJsonPath('data.pulse_enabled', false)
        ->assertJsonPath('data.throughput', []);
});

test('the queue-monitoring module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('queue-monitoring', false);

    $this->actingAs($this->admin)->getJson('/api/v1/queues')->assertNotFound();
});
