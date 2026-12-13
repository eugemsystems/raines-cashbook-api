<?php

use App\Http\Controllers\Api\V1\Admin\ListAttachmentsController;
use App\Http\Controllers\Api\V1\Media\DestroyAttachmentController;
use App\Http\Controllers\Api\V1\Media\StoreAttachmentController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by MediaServiceProvider::boot() only while the `media` module is
// enabled.

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:media'])->group(function (): void {
    Route::get('admin/media', fn () => Inertia::render('admin/media'))
        ->middleware('can:media.library.view')
        ->name('admin.media.edit');

    Route::get('settings/media', fn () => Inertia::render('settings/media'))
        ->middleware('can:media.settings.manage')
        ->name('media.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:media'])->group(function (): void {
    Route::post('api/v1/media', StoreAttachmentController::class)
        ->middleware('can:media.attachments.upload')
        ->name('api.v1.media.store');

    Route::get('api/v1/admin/media', ListAttachmentsController::class)
        ->middleware('can:media.library.view')
        ->name('api.v1.admin.media.index');

    Route::delete('api/v1/admin/media/{attachment:ulid}', DestroyAttachmentController::class)
        ->middleware('can:media.attachments.delete')
        ->name('api.v1.admin.media.destroy');
});
