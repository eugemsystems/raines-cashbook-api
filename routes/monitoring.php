<?php

use App\Http\Controllers\Api\V1\Monitoring\ClearLogsController;
use App\Http\Controllers\Api\V1\Monitoring\ListLogEntriesController;
use App\Http\Controllers\Api\V1\Monitoring\ShowMonitoringStatusController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by MonitoringServiceProvider::boot() only while the `monitoring`
// module is enabled. Pulse's own /pulse route is registered by its package
// regardless (gated instead by the `viewPulse` Gate defined in
// MonitoringServiceProvider, which only exists while this module is on).

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:monitoring'])->group(function (): void {
    Route::get('admin/monitoring', fn () => Inertia::render('admin/monitoring'))
        ->middleware('can:monitoring.dashboard.view')
        ->name('admin.monitoring.edit');

    Route::get('settings/monitoring', fn () => Inertia::render('settings/monitoring'))
        ->middleware('can:monitoring.settings.manage')
        ->name('monitoring.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:monitoring'])->prefix('api/v1/monitoring')->name('api.v1.monitoring.')->group(function (): void {
    Route::get('/', ShowMonitoringStatusController::class)->middleware('can:monitoring.dashboard.view')->name('show');
    Route::get('/logs', ListLogEntriesController::class)->middleware('can:monitoring.dashboard.view')->name('logs.index');
    Route::post('/logs/clear', ClearLogsController::class)->middleware('can:monitoring.settings.manage')->name('logs.clear');
});
