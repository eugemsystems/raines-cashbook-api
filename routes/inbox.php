<?php

use App\Http\Controllers\Api\V1\Inbox\BankConnectionsController;
use App\Http\Controllers\Api\V1\Inbox\InboundWebhookController;
use App\Http\Controllers\Api\V1\Inbox\InboxController;
use Illuminate\Support\Facades\Route;

// Loaded by InboxServiceProvider only while the `inbox` module is on: email/WhatsApp/upload inbox and bank feeds.
Route::middleware(['api', 'module:inbox'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    // Provider callbacks: signature-verified, no session or token, exempt from maintenance mode (bootstrap/app.php).
    Route::middleware('throttle:120,1')->prefix('webhooks')->name('webhooks.')->group(function (): void {
        Route::post('inbound-email', [InboundWebhookController::class, 'email'])->name('inbound-email');
        Route::get('whatsapp', [InboundWebhookController::class, 'whatsappVerify'])->name('whatsapp.verify');
        Route::post('whatsapp', [InboundWebhookController::class, 'whatsapp'])->name('whatsapp');
    });

    Route::middleware(['auth:sanctum', 'business.member'])->prefix('businesses/{business:ulid}')->name('businesses.')->group(function (): void {
        Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
        Route::get('inbox/settings', [InboxController::class, 'settings'])->name('inbox.settings');
        Route::get('inbox/{item}', [InboxController::class, 'show'])->name('inbox.show');
        Route::get('inbox/{item}/file', [InboxController::class, 'file'])->name('inbox.file');
        Route::get('bank-connections', [BankConnectionsController::class, 'index'])->name('bank-connections.index');

        Route::group([], function (): void {
            Route::put('inbox/settings', [InboxController::class, 'updateSettings'])->name('inbox.settings.update');
            Route::post('inbox/settings/rotate-address', [InboxController::class, 'rotate'])->name('inbox.settings.rotate');
            Route::post('inbox/upload', [InboxController::class, 'upload'])->middleware('throttle:20,1')->name('inbox.upload');
            Route::patch('inbox/{item}', [InboxController::class, 'update'])->name('inbox.update');
            Route::post('inbox/{item}/accept', [InboxController::class, 'accept'])->name('inbox.accept');
            Route::post('inbox/{item}/reject', [InboxController::class, 'reject'])->name('inbox.reject');
            Route::post('bank-connections', [BankConnectionsController::class, 'store'])->name('bank-connections.store');
            Route::post('bank-connections/{connection}/sync', [BankConnectionsController::class, 'sync'])->middleware('throttle:12,60')->name('bank-connections.sync');
            Route::delete('bank-connections/{connection}', [BankConnectionsController::class, 'destroy'])->name('bank-connections.destroy');
        });
    });
});
