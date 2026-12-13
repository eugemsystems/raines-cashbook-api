<?php

use App\Http\Controllers\Api\V1\Health\ListHealthChecksController;
use App\Http\Controllers\Api\V1\Health\ShowHealthStatusController;
use App\Http\Middleware\EnsureHealthEndpointAccessible;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by HealthServiceProvider::boot() only while the `health` module is
// enabled. `module:health` is applied on every group below regardless — a
// route:cache built while the module was on would otherwise still serve
// these from cache after it's switched off (see routes/notes.php for the
// full explanation).

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:health'])->group(function (): void {
    Route::get('admin/health', fn () => Inertia::render('admin/health'))
        ->middleware('can:health.dashboard.view')
        ->name('admin.health.edit');

    Route::get('settings/health', fn () => Inertia::render('settings/health'))
        ->middleware('can:health.settings.manage')
        ->name('health.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:health'])->prefix('api/v1/health')->name('api.v1.health.')->group(function (): void {
    Route::get('/', ListHealthChecksController::class)->middleware('can:health.dashboard.view')->name('index');
});

// Outside every permission and every /admin prefix on purpose — this is
// what an external uptime monitor (or a load balancer) hits directly.
Route::middleware(['api', 'module:health', EnsureHealthEndpointAccessible::class])
    ->get('health', ShowHealthStatusController::class)
    ->name('health.status');
