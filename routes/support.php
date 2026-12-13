<?php

use App\Http\Controllers\Api\V1\Admin\Support\SupportAdminController;
use App\Http\Controllers\Api\V1\Support\TicketsController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by SupportServiceProvider only while the `support` module is on. Contacting support never needs a live subscription.
Route::middleware(['api', 'module:support'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::middleware('auth:sanctum')->prefix('support/tickets')->name('support.tickets.')->group(function (): void {
        Route::get('/', [TicketsController::class, 'index'])->name('index');
        Route::post('/', [TicketsController::class, 'store'])->middleware('throttle:10,60')->name('store');
        Route::get('summary', [TicketsController::class, 'summary'])->name('summary');
        Route::get('{ticket}', [TicketsController::class, 'show'])->name('show');
        Route::post('{ticket}/messages', [TicketsController::class, 'reply'])->middleware('throttle:30,60')->name('reply');
        Route::post('{ticket}/close', [TicketsController::class, 'close'])->name('close');
        Route::get('{ticket}/files/{file}', [TicketsController::class, 'file'])->name('file');
    });

    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:support.tickets.manage'])->prefix('admin/support/tickets')->name('admin.support.tickets.')->group(function (): void {
        Route::get('/', [SupportAdminController::class, 'index'])->name('index');
        Route::get('{ticket}', [SupportAdminController::class, 'show'])->name('show');
        Route::post('{ticket}/messages', [SupportAdminController::class, 'reply'])->name('reply');
        Route::patch('{ticket}', [SupportAdminController::class, 'update'])->name('update');
        Route::get('{ticket}/files/{file}', [SupportAdminController::class, 'file'])->name('file');
    });
});

// The staff inbox page; its data comes from the admin API above.
Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:support'])->group(function (): void {
    Route::get('admin/support', fn () => Inertia::render('admin/support'))->middleware('can:support.tickets.manage')->name('admin.support.index');
});
