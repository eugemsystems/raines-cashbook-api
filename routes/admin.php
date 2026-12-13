<?php

use App\Models\User;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Each page uses the same granular permission its own API reads from
// (routes/api.php) — the delegated helpdesk role (Section 6.5, `level2`)
// needs to actually reach the Users page, not just call its API, and the
// same reasoning now applies to every module (Section 6.3 — "the whole
// system is permissions configured").
Route::middleware(['auth', 'verified', RequirePassword::class, 'ip.allowlist'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        // The hub: cards for every admin page the user may open (filtered client-side by permission and module).
        Route::get('/', fn () => Inertia::render('admin/index'))->name('index');
        // The Cashbook (product) back office has its own hub, apart from the template's pages above.
        Route::get('cashbook', fn () => Inertia::render('admin/cashbook'))->name('cashbook');
        Route::get('ai', fn () => Inertia::render('admin/ai'))->middleware('can:coach.settings.manage')->name('ai.edit');
        Route::get('site-scripts', fn () => Inertia::render('admin/site-scripts'))->middleware('can:core.site_scripts.manage')->name('site-scripts.edit');
        Route::get('users', fn () => Inertia::render('admin/users'))
            ->middleware('can:core.users.view')
            ->name('users.edit');
        Route::get('users/create', fn () => Inertia::render('admin/user-create'))
            ->middleware('can:core.users.create')
            ->name('users.create');
        // Addressed by ULID, not the sequential id — the id never appears in a
        // browser URL. `withTrashed` so a deleted user's page (and its
        // Restore button) still opens.
        Route::get('users/{user:ulid}', fn (User $user) => Inertia::render('admin/user-show', ['userId' => $user->id]))
            ->middleware('can:core.users.view')
            ->withTrashed()
            ->name('users.show');
        Route::get('audit-log', fn () => Inertia::render('admin/audit-log'))
            ->middleware('can:core.audit.view')
            ->name('audit-log.edit');
        Route::get('elevations', fn () => Inertia::render('admin/elevations'))
            ->middleware('can:core.elevations.manage')
            ->name('elevations.edit');
        Route::get('ip-allowlist', fn () => Inertia::render('admin/ip-allowlist'))
            ->middleware('can:core.ip_allowlist.manage')
            ->name('ip-allowlist.edit');
        Route::get('roles', fn () => Inertia::render('admin/roles'))
            ->middleware('can:core.roles.manage')
            ->name('roles.edit');
    });
