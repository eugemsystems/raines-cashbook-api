<?php

use App\Http\Controllers\Api\V1\Queues\ShowQueuesStatusController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by QueueMonitoringServiceProvider::boot() only while the
// `queue-monitoring` module is enabled.

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:queue-monitoring'])
    ->get('admin/queues', fn () => Inertia::render('admin/queues'))
    ->middleware('can:queue-monitoring.dashboard.view')
    ->name('admin.queues.edit');

Route::middleware(['api', 'auth:sanctum', 'module:queue-monitoring', 'can:queue-monitoring.dashboard.view'])
    ->get('api/v1/queues', ShowQueuesStatusController::class)
    ->name('api.v1.queues.show');
