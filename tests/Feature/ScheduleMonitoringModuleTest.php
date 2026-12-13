<?php

use App\Models\User;
use App\Services\ModuleManager;
use App\Services\ScheduleOverdueChecker;
use Database\Seeders\RoleSeeder;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the schedule-monitoring module is enabled by default', function () {
    expect(app(ModuleManager::class)->isEnabled('schedule-monitoring'))->toBeTrue();
});

test('only someone with schedule-monitoring.dashboard.view can list monitored tasks', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/scheduled-tasks')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/scheduled-tasks')->assertOk()->assertJsonStructure(['data']);
});

test('the schedule-monitoring module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('schedule-monitoring', false);

    $this->actingAs($this->admin)->getJson('/api/v1/scheduled-tasks')->assertNotFound();
});

test('a task past its cron schedule plus grace period is flagged overdue', function () {
    $task = MonitoredScheduledTask::create([
        'name' => 'demo:task',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
        'last_finished_at' => now()->subHours(2),
    ]);

    expect(app(ScheduleOverdueChecker::class)->isOverdue($task->fresh()))->toBeTrue();
});

test('a task that ran recently is not flagged overdue', function () {
    $task = MonitoredScheduledTask::create([
        'name' => 'demo:task',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
        'last_finished_at' => now(),
    ]);

    expect(app(ScheduleOverdueChecker::class)->isOverdue($task->fresh()))->toBeFalse();
});

test('only someone with schedule-monitoring.settings.manage can run a task manually', function () {
    $task = MonitoredScheduledTask::create([
        'name' => 'inspire',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
    ]);

    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->postJson("/api/v1/scheduled-tasks/{$task->id}/run")->assertForbidden();
});

test('an admin can run a real registered command manually', function () {
    $task = MonitoredScheduledTask::create([
        'name' => 'inspire',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
    ]);

    $this->actingAs($this->admin)->postJson("/api/v1/scheduled-tasks/{$task->id}/run")
        ->assertOk()
        ->assertJsonPath('message', 'Ran "inspire".');

    // Artisan::call() bypasses the scheduler's own event listeners, so the
    // controller must update these itself — otherwise a manually-run task
    // stays flagged overdue forever.
    expect($task->fresh()->last_finished_at)->not->toBeNull();
});

test('a task name that is not a real Artisan command is rejected', function () {
    $task = MonitoredScheduledTask::create([
        'name' => 'not:a-real-command',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
    ]);

    $this->actingAs($this->admin)->postJson("/api/v1/scheduled-tasks/{$task->id}/run")->assertUnprocessable();
});
