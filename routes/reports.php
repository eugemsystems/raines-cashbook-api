<?php

use App\Http\Controllers\Api\V1\Reports\ReportsController;
use Illuminate\Support\Facades\Route;

// Loaded by ReportsServiceProvider only while the `reports` module is on.
// The browser opens this one with a short-lived signed link, so it carries no token and has no {business} segment.
Route::middleware(['api', 'module:reports', 'signed'])->get('api/v1/reports/{report}/download', [ReportsController::class, 'download'])->name('api.v1.reports.download');

Route::middleware(['api', 'module:reports'])->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.reports.')->group(function (): void {
    Route::middleware(['auth:sanctum', 'business.member'])->group(function (): void {
        Route::get('reports', [ReportsController::class, 'index'])->name('index');
        Route::post('backup', [ReportsController::class, 'backup'])->middleware('throttle:5,60')->name('backup');
        Route::get('reports/preview', [ReportsController::class, 'preview'])->middleware('throttle:60,1')->name('preview');
        Route::get('reports/detailed', [ReportsController::class, 'detailed'])->middleware('throttle:60,1')->name('detailed');
        Route::post('reports', [ReportsController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('reports/{report}', [ReportsController::class, 'show'])->name('show');
    });
});
