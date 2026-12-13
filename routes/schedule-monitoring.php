<?php

use App\Http\Controllers\Api\V1\ScheduleMonitoring\ListScheduledTasksController;
use App\Http\Controllers\Api\V1\ScheduleMonitoring\RunScheduledTaskController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by ScheduleMonitoringServiceProvider::boot() only while the
// `schedule-monitoring` module is enabled.

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:schedule-monitoring'])->group(function (): void {
    Route::get('admin/scheduled-tasks', fn () => Inertia::render('admin/scheduled-tasks'))
        ->middleware('can:schedule-monitoring.dashboard.view')
        ->name('admin.scheduled-tasks.edit');

    Route::get('settings/scheduled-tasks', fn () => Inertia::render('settings/scheduled-tasks'))
        ->middleware('can:schedule-monitoring.settings.manage')
        ->name('scheduled-tasks.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:schedule-monitoring'])->prefix('api/v1/scheduled-tasks')->name('api.v1.scheduled-tasks.')->group(function (): void {
    Route::get('/', ListScheduledTasksController::class)->middleware('can:schedule-monitoring.dashboard.view')->name('index');
    Route::post('/{task}/run', RunScheduledTaskController::class)->middleware('can:schedule-monitoring.settings.manage')->name('run');
});
