<?php

use Illuminate\Support\Facades\Route;

// No landing page here: the customer website is the front end. Signed-in staff go on from /login to the dashboard.
Route::get('/', fn () => redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::inertia('notifications', 'notifications/index')->name('notifications.index');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/docs.php';
