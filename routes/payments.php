<?php

use App\Http\Controllers\Api\V1\Payments\CashCollectionsController;
use App\Http\Controllers\Api\V1\Payments\FieldExpensesController;
use App\Http\Controllers\Api\V1\Payments\IncomingPaymentsController;
use App\Http\Controllers\Api\V1\Payments\RainesWebhookController;
use Illuminate\Support\Facades\Route;

// Loaded by PaymentsServiceProvider only while the `payments` module is on: money reported by the Raines shop, checked here.
Route::middleware(['api', 'module:payments'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    // Signed by the shop; no session or token; exempt from maintenance mode like the other provider callbacks.
    Route::middleware('throttle:240,1')->post('webhooks/raines', RainesWebhookController::class)->name('webhooks.raines');
    Route::middleware('throttle:60,1')->post('webhooks/raines/check', [RainesWebhookController::class, 'check'])->name('webhooks.raines.check');

    Route::middleware(['auth:sanctum', 'business.member', 'business.can:payments.review'])->prefix('businesses/{business:ulid}')->name('businesses.')->group(function (): void {
        Route::get('incoming-payments', [IncomingPaymentsController::class, 'index'])->name('incoming-payments.index');
        Route::post('incoming-payments/{payment}/approve', [IncomingPaymentsController::class, 'approve'])->name('incoming-payments.approve');
        Route::post('incoming-payments/{payment}/reject', [IncomingPaymentsController::class, 'reject'])->name('incoming-payments.reject');
    });

    // Cash handed out against a one-time code. Who may do what is checked in the controller (request, issue, or both).
    Route::middleware(['auth:sanctum', 'business.member'])->prefix('businesses/{business:ulid}')->name('businesses.')->group(function (): void {
        Route::get('cash-collections', [CashCollectionsController::class, 'index'])->name('cash-collections.index');
        Route::post('cash-collections', [CashCollectionsController::class, 'store'])->middleware('throttle:30,1')->name('cash-collections.store');
        Route::post('cash-collections/{collection}/issue', [CashCollectionsController::class, 'issue'])->middleware('throttle:20,1')->name('cash-collections.issue');
        Route::post('cash-collections/{collection}/new-code', [CashCollectionsController::class, 'newCode'])->middleware('throttle:30,1')->name('cash-collections.new-code');
        Route::post('cash-collections/{collection}/cancel', [CashCollectionsController::class, 'cancel'])->name('cash-collections.cancel');
    });

    // Field staff: spend recorded in the field, and paid back what came from their own pocket.
    Route::middleware(['auth:sanctum', 'business.member'])->prefix('businesses/{business:ulid}')->name('businesses.')->group(function (): void {
        Route::middleware('business.can:expenses.field')->group(function (): void {
            Route::get('field-expenses', [FieldExpensesController::class, 'mine'])->name('field-expenses.mine');
            Route::post('field-expenses', [FieldExpensesController::class, 'store'])->name('field-expenses.store');
        });
        Route::middleware('business.can:expenses.reimburse')->group(function (): void {
            Route::get('field-expenses/owed', [FieldExpensesController::class, 'owed'])->name('field-expenses.owed');
            Route::post('field-expenses/reimburse/{person}', [FieldExpensesController::class, 'reimburse'])->name('field-expenses.reimburse');
        });
    });
});
