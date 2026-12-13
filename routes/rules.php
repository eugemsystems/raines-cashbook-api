<?php

use App\Http\Controllers\Api\V1\Rules\RulesController;
use Illuminate\Support\Facades\Route;

// Loaded by RulesServiceProvider only while the `rules` module is on.
Route::middleware(['api', 'auth:sanctum', 'module:rules', 'business.member', 'business.can:rules.manage'])->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.rules.')->group(function (): void {
    Route::get('rules', [RulesController::class, 'index'])->name('index');
    Route::get('rule-runs', [RulesController::class, 'runs'])->name('runs');
    Route::get('rules/{rule}', [RulesController::class, 'show'])->name('show');
    Route::post('rules/{rule}/preview', [RulesController::class, 'preview'])->name('preview');

    Route::group([], function (): void {
        Route::post('rules', [RulesController::class, 'store'])->name('store');
        Route::patch('rules/{rule}', [RulesController::class, 'update'])->name('update');
        Route::delete('rules/{rule}', [RulesController::class, 'destroy'])->name('destroy');
        Route::post('rules/{rule}/run', [RulesController::class, 'run'])->name('run');
        Route::post('rule-runs/{run}/undo', [RulesController::class, 'undo'])->name('undo');
    });
});
