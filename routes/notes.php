<?php

use App\Http\Controllers\Api\V1\Notes\DestroyNoteController;
use App\Http\Controllers\Api\V1\Notes\ListNotesController;
use App\Http\Controllers\Api\V1\Notes\StoreNoteController;
use App\Http\Controllers\Api\V1\Notes\UpdateNoteController;
use App\Http\Controllers\Api\V1\Notes\UpdateNotePositionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by NotesServiceProvider::boot() only while the `notes` module is
// enabled. The `module:notes` middleware is still applied on every group
// below: a disabled provider stops these from being *registered*, but a
// `route:cache` built while the module was on would still serve them from
// the cache without it — this is the actual runtime 404 for that case.

Route::middleware(['web', 'auth', 'verified', 'module:notes'])->group(function (): void {
    Route::get('notes', fn () => Inertia::render('notes/index'))->name('notes.index');
});

Route::middleware(['api', 'auth:sanctum', 'module:notes'])->prefix('api/v1/notes')->name('api.v1.notes.')->group(function (): void {
    Route::get('/', ListNotesController::class)->name('index');
    Route::post('/', StoreNoteController::class)->name('store');
    Route::patch('/{note:ulid}', UpdateNoteController::class)->name('update');
    Route::patch('/{note:ulid}/position', UpdateNotePositionController::class)->name('position');
    Route::delete('/{note:ulid}', DestroyNoteController::class)->name('destroy');
});
