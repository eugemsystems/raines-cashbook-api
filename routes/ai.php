<?php

use App\Http\Controllers\Api\V1\Ai\AiController;
use Illuminate\Support\Facades\Route;

// Loaded by AiServiceProvider only while the `ai-assist` module is on.
Route::middleware(['api', 'auth:sanctum', 'module:ai-assist', 'business.member'])->prefix('api/v1/businesses/{business:ulid}/ai')->name('api.v1.businesses.ai.')->group(function (): void {
    Route::get('usage', [AiController::class, 'usage'])->name('usage');

    Route::group([], function (): void {
        Route::post('suggest-category', [AiController::class, 'suggestCategory'])->middleware('throttle:30,1')->name('suggest-category');
        Route::post('extract-receipt', [AiController::class, 'extractReceipt'])->middleware('throttle:10,1')->name('extract-receipt');
        Route::post('suggestions/{suggestion}/feedback', [AiController::class, 'feedback'])->name('feedback');
        Route::post('reconciliations/{reconciliation}/lines/{line}/ai-match', [AiController::class, 'matchAssist'])->middleware('throttle:30,1')->name('ai-match');
    });
});
