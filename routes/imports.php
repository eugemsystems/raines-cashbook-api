<?php

use App\Http\Controllers\Api\V1\Imports\ImportsController;
use Illuminate\Support\Facades\Route;

// Loaded by ImportsServiceProvider only while the `imports` module is on. Imports write data, so an expired
// subscription is read-only here; the downloadable templates stay open.
Route::middleware(['api', 'auth:sanctum', 'module:imports', 'business.member'])->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.imports.')->group(function (): void {
    Route::get('imports/templates/{kind}', [ImportsController::class, 'template'])->name('template');

    Route::group([], function (): void {
        Route::post('imports', [ImportsController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('imports/{import}', [ImportsController::class, 'show'])->name('show');
        Route::put('imports/{import}/mapping', [ImportsController::class, 'mapping'])->name('mapping');
        Route::post('imports/{import}/validate', [ImportsController::class, 'validateImport'])->name('validate');
        Route::post('imports/{import}/commit', [ImportsController::class, 'commit'])->name('commit');
        Route::delete('imports/{import}', [ImportsController::class, 'destroy'])->name('destroy');
        Route::get('imports/{import}/errors', [ImportsController::class, 'errors'])->name('errors');
    });
});
