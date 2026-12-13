<?php

use App\Http\Controllers\Api\V1\Backups\ListBackupsController;
use App\Http\Controllers\Api\V1\Backups\RunBackupController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by BackupsServiceProvider::boot() only while the `backups` module
// is enabled.

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:backups'])->group(function (): void {
    Route::get('admin/backups', fn () => Inertia::render('admin/backups'))
        ->middleware('can:backups.dashboard.view')
        ->name('admin.backups.edit');

    Route::get('settings/backups', fn () => Inertia::render('settings/backups'))
        ->middleware('can:backups.settings.manage')
        ->name('backups.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:backups'])->prefix('api/v1/backups')->name('api.v1.backups.')->group(function (): void {
    Route::get('/', ListBackupsController::class)->middleware('can:backups.dashboard.view')->name('index');
    Route::post('/run', RunBackupController::class)->middleware('can:backups.settings.manage')->name('run');
});
