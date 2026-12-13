<?php

use App\Http\Controllers\Api\V1\Todos\DestroyTodoController;
use App\Http\Controllers\Api\V1\Todos\ListAssignableUsersController;
use App\Http\Controllers\Api\V1\Todos\ListTodosController;
use App\Http\Controllers\Api\V1\Todos\StoreTodoController;
use App\Http\Controllers\Api\V1\Todos\UpdateTodoController;
use App\Http\Controllers\Api\V1\Todos\UpdateTodoQuickController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by TodosServiceProvider::boot() only while the `todos` module is
// enabled. `module:todos` is applied on every group below regardless — a
// route:cache built while the module was on would otherwise still serve
// these from cache after it's switched off (see routes/notes.php for the
// full explanation, this module follows the same pattern).

Route::middleware(['web', 'auth', 'verified', 'module:todos'])->group(function (): void {
    Route::get('todos', fn () => Inertia::render('todos/index'))->name('todos.index');

    Route::get('settings/todo-assignment', fn () => Inertia::render('settings/todo-assignment'))
        ->middleware(['can:todos.settings.manage', RequirePassword::class])
        ->name('todo-assignment.edit');
});

Route::middleware(['api', 'auth:sanctum', 'module:todos'])->prefix('api/v1/todos')->name('api.v1.todos.')->group(function (): void {
    Route::get('/', ListTodosController::class)->name('index');
    Route::post('/', StoreTodoController::class)->name('store');
    Route::get('/assignable-users', ListAssignableUsersController::class)->name('assignable-users');
    Route::patch('/{todo:ulid}', UpdateTodoController::class)->name('update');
    Route::patch('/{todo:ulid}/quick', UpdateTodoQuickController::class)->name('quick');
    Route::delete('/{todo:ulid}', DestroyTodoController::class)->name('destroy');
});
