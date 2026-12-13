<?php

use App\Http\Controllers\Api\V1\Admin\Content\ContentAdminController;
use App\Http\Controllers\Api\V1\Content\HelpController;
use App\Http\Controllers\Api\V1\Content\WhatsNewController;
use Illuminate\Support\Facades\Route;

// Loaded by ContentServiceProvider only while the `content` module is on.
Route::middleware(['api', 'module:content'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::get('public/help', [HelpController::class, 'index'])->middleware('throttle:60,1')->name('help.index');
    Route::get('public/help/search', [HelpController::class, 'search'])->middleware('throttle:60,1')->name('help.search');
    Route::get('public/help/{slug}', [HelpController::class, 'show'])->middleware('throttle:60,1')->name('help.show');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('whats-new', [WhatsNewController::class, 'index'])->name('whats-new.index');
        Route::post('whats-new/read', [WhatsNewController::class, 'markRead'])->name('whats-new.read');
    });

    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:content.articles.manage'])->prefix('admin/content')->name('admin.content.')->group(function (): void {
        Route::get('help-categories', [ContentAdminController::class, 'categories'])->name('categories.index');
        Route::post('help-categories', [ContentAdminController::class, 'storeCategory'])->name('categories.store');
        Route::patch('help-categories/{category}', [ContentAdminController::class, 'updateCategory'])->name('categories.update');
        Route::delete('help-categories/{category}', [ContentAdminController::class, 'destroyCategory'])->name('categories.destroy');
        Route::get('help-articles', [ContentAdminController::class, 'articles'])->name('articles.index');
        Route::post('help-articles', [ContentAdminController::class, 'storeArticle'])->name('articles.store');
        Route::patch('help-articles/{article}', [ContentAdminController::class, 'updateArticle'])->name('articles.update');
        Route::delete('help-articles/{article}', [ContentAdminController::class, 'destroyArticle'])->name('articles.destroy');
        Route::get('changelog', [ContentAdminController::class, 'changelog'])->name('changelog.index');
        Route::post('changelog', [ContentAdminController::class, 'storeEntry'])->name('changelog.store');
        Route::patch('changelog/{entry}', [ContentAdminController::class, 'updateEntry'])->name('changelog.update');
        Route::delete('changelog/{entry}', [ContentAdminController::class, 'destroyEntry'])->name('changelog.destroy');
    });
});
