<?php

use App\Http\Controllers\Api\V1\Maintenance\DisableMaintenanceController;
use App\Http\Controllers\Api\V1\Maintenance\EnableMaintenanceController;
use App\Http\Controllers\Api\V1\Maintenance\ShowMaintenanceStatusController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by MaintenanceServiceProvider::boot() only while the `maintenance`
// module is enabled. Both this file's web routes and its API routes are
// listed in bootstrap/app.php's preventRequestsDuringMaintenance() except
// list — otherwise going down would also 503 the controls needed to come
// back up.

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:maintenance'])->group(function (): void {
    Route::get('admin/maintenance', fn () => Inertia::render('admin/maintenance'))
        ->middleware('can:maintenance.status.toggle')
        ->name('admin.maintenance.edit');

    Route::get('settings/maintenance', fn () => Inertia::render('settings/maintenance'))
        ->middleware('can:maintenance.status.toggle')
        ->name('maintenance.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:maintenance', 'can:maintenance.status.toggle'])
    ->prefix('api/v1/maintenance')
    ->name('api.v1.maintenance.')
    ->group(function (): void {
        Route::get('/', ShowMaintenanceStatusController::class)->name('show');
        Route::post('/down', EnableMaintenanceController::class)->name('down');
        Route::post('/up', DisableMaintenanceController::class)->name('up');
    });
