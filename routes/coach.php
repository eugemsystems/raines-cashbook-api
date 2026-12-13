<?php

use App\Http\Controllers\Api\V1\Admin\Coach\CoachUsageController;
use App\Http\Controllers\Api\V1\Coach\CoachController;
use Illuminate\Support\Facades\Route;

// Loaded by CoachServiceProvider only while the `coach` module is on (beta: off by default).
Route::middleware(['api', 'module:coach'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::middleware(['auth:sanctum', 'business.member'])->prefix('businesses/{business:ulid}/coach')->name('businesses.coach.')->group(function (): void {
        Route::get('suggestions', [CoachController::class, 'suggestions'])->name('suggestions');
        Route::get('conversations', [CoachController::class, 'index'])->name('conversations.index');
        Route::get('conversations/{conversation}', [CoachController::class, 'show'])->name('conversations.show');
        Route::delete('conversations/{conversation}', [CoachController::class, 'destroy'])->name('conversations.destroy');
        Route::patch('settings', [CoachController::class, 'settings'])->name('settings');

        Route::group([], function (): void {
            Route::post('conversations', [CoachController::class, 'store'])->name('conversations.store');
            Route::post('conversations/{conversation}/messages', [CoachController::class, 'ask'])->middleware('throttle:coach')->name('conversations.ask');
        });
    });

    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:coach.usage.view'])->get('admin/coach/usage', [CoachUsageController::class, 'index'])->name('admin.coach.usage');
});
