<?php

use App\Http\Controllers\Api\V1\Recurring\RecurringController;
use Illuminate\Support\Facades\Route;

// Loaded by RecurringServiceProvider only while the `recurring` module is on.
Route::middleware(['api', 'auth:sanctum', 'module:recurring', 'business.member'])->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.recurring.')->group(function (): void {
    Route::get('recurring', [RecurringController::class, 'index'])->name('index');
    Route::get('recurring/upcoming', [RecurringController::class, 'upcoming'])->name('upcoming');
    Route::get('recurring/{rule}', [RecurringController::class, 'show'])->name('show');
    Route::get('recurring/{rule}/occurrences', [RecurringController::class, 'occurrences'])->name('occurrences');

    Route::middleware(['business.can:operations.manage'])->group(function (): void {
        Route::post('recurring', [RecurringController::class, 'store'])->name('store');
        Route::patch('recurring/{rule}', [RecurringController::class, 'update'])->name('update');
        Route::delete('recurring/{rule}', [RecurringController::class, 'destroy'])->name('destroy');
        Route::post('recurring/{rule}/pause', [RecurringController::class, 'pause'])->name('pause');
        Route::post('recurring/{rule}/resume', [RecurringController::class, 'resume'])->name('resume');
        Route::post('recurring/{rule}/run-now', [RecurringController::class, 'runNow'])->name('run-now');
        Route::post('recurring/{rule}/occurrences/{occurrence}/approve', [RecurringController::class, 'approve'])->name('approve');
        Route::post('recurring/{rule}/occurrences/{occurrence}/skip', [RecurringController::class, 'skip'])->name('skip');
    });
});
