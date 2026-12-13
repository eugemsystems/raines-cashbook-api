<?php

use App\Http\Controllers\Api\V1\Reconciliation\ReconciliationController;
use Illuminate\Support\Facades\Route;

// Loaded by ReconciliationServiceProvider only while the `reconciliation` module is on. Needs the `reconcile` capability.
Route::middleware(['api', 'auth:sanctum', 'module:reconciliation', 'business.member'])->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.reconciliation.')->group(function (): void {
    Route::get('statements', [ReconciliationController::class, 'statements'])->name('statements');
    Route::get('statements/coverage', [ReconciliationController::class, 'coverage'])->name('statements.coverage');
    Route::get('statements/{statement}', [ReconciliationController::class, 'showStatement'])->name('statements.show');
    Route::get('reconciliations', [ReconciliationController::class, 'index'])->name('index');
    Route::get('reconciliations/{reconciliation}', [ReconciliationController::class, 'show'])->name('show');
    Route::get('reconciliations/{reconciliation}/variance', [ReconciliationController::class, 'variance'])->name('variance');

    Route::group([], function (): void {
        Route::post('statements', [ReconciliationController::class, 'storeStatement'])->middleware('throttle:20,1')->name('statements.store');
        Route::delete('statements/{statement}', [ReconciliationController::class, 'destroyStatement'])->name('statements.destroy');
        Route::post('reconciliations', [ReconciliationController::class, 'store'])->name('store');
        Route::post('reconciliations/{reconciliation}/auto-match', [ReconciliationController::class, 'autoMatch'])->name('auto-match');
        Route::post('reconciliations/{reconciliation}/matches', [ReconciliationController::class, 'addMatch'])->name('matches.store');
        Route::post('reconciliations/{reconciliation}/matches/{match}/confirm', [ReconciliationController::class, 'confirmMatch'])->name('matches.confirm');
        Route::post('reconciliations/{reconciliation}/matches/{match}/reject', [ReconciliationController::class, 'rejectMatch'])->name('matches.reject');
        Route::delete('reconciliations/{reconciliation}/matches/{match}', [ReconciliationController::class, 'destroyMatch'])->name('matches.destroy');
        Route::post('reconciliations/{reconciliation}/lines/{line}/ignore', [ReconciliationController::class, 'ignoreLine'])->name('lines.ignore');
        Route::post('reconciliations/{reconciliation}/lines/{line}/unignore', [ReconciliationController::class, 'unignoreLine'])->name('lines.unignore');
        Route::post('reconciliations/{reconciliation}/create-entry-from-line', [ReconciliationController::class, 'createEntry'])->name('create-entry');
        Route::post('reconciliations/{reconciliation}/complete', [ReconciliationController::class, 'complete'])->name('complete');
        Route::post('reconciliations/{reconciliation}/account', [ReconciliationController::class, 'changeAccount'])->name('account');
        Route::delete('reconciliations/{reconciliation}', [ReconciliationController::class, 'cancel'])->name('cancel');
        Route::post('reconciliations/{reconciliation}/reopen', [ReconciliationController::class, 'reopen'])->name('reopen');
    });
});
