<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// A variable, not a constant: this file is required again for every app
// boot (each test boots its own), and a constant can only be defined once.
$systemSettingsPages = [
    'core.branding.manage' => 'branding.edit',
    'core.mail.manage' => 'mail.edit',
    'core.sign_in.manage' => 'sign-in.edit',
    'core.compliance.manage' => 'compliance.edit',
    'core.security_policy.manage' => 'security-policy.edit',
    'core.communications.manage' => 'communications.edit',
    'core.modules.manage' => 'modules.edit',
    'core.tables.manage' => 'tables.edit',
];

Route::middleware(['auth'])->group(function () {
    Route::inertia('settings', 'settings/index')->name('settings.index');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () use ($systemSettingsPages) {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    // The AI keys moved to the Cashbook menu; old bookmarks still work.
    Route::redirect('settings/ai', '/admin/ai');

    // Split into one page per settings group (Branding, Mail, Sign-in,
    // Compliance, Security Policy, Communications) rather than one long
    // crowded page — each still reads/writes the same PUT /settings/system
    // API, this is purely how the admin UI organizes it.
    // Each page needs only its own permission — a role trusted with the mail
    // settings can't open (or save) branding, and vice versa.
    Route::middleware([RequirePassword::class])->group(function () use ($systemSettingsPages): void {
        // The single "System" entry in the sidebar lands on the first page
        // this person is allowed into.
        Route::get('settings/system', function (Request $request) use ($systemSettingsPages) {
            foreach ($systemSettingsPages as $permission => $routeName) {
                if ($request->user()->can($permission)) {
                    return redirect()->route($routeName);
                }
            }

            abort(403);
        })->name('system.edit');

        Route::get('settings/branding', fn () => Inertia::render('settings/branding'))->middleware('can:core.branding.manage')->name('branding.edit');
        Route::get('settings/mail', fn () => Inertia::render('settings/mail'))->middleware('can:core.mail.manage')->name('mail.edit');
        Route::get('settings/sign-in', fn () => Inertia::render('settings/sign-in'))->middleware('can:core.sign_in.manage')->name('sign-in.edit');
        Route::get('settings/compliance', fn () => Inertia::render('settings/compliance'))->middleware('can:core.compliance.manage')->name('compliance.edit');
        Route::get('settings/security-policy', fn () => Inertia::render('settings/security-policy'))->middleware('can:core.security_policy.manage')->name('security-policy.edit');
        Route::get('settings/modules', fn () => Inertia::render('settings/modules'))->middleware('can:core.modules.manage')->name('modules.edit');
        Route::get('settings/tables', fn () => Inertia::render('settings/tables'))->middleware('can:core.tables.manage')->name('tables.edit');
        Route::get('settings/communications', fn () => Inertia::render('settings/communications'))->middleware('can:core.communications.manage')->name('communications.edit');

        // Always registered (so Wayfinder always generates its route helper)
        // — the page itself only shows the link while `apiDocsEnabled`
        // (app.debug) is on, same as the Swagger UI route it opens (routes/docs.php).
        Route::get('settings/api-docs', fn () => Inertia::render('settings/api-docs'))->middleware('can:core.communications.manage')->name('api-docs.edit');
    });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
