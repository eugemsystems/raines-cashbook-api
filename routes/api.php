<?php

use App\Http\Controllers\Api\V1\Admin\Coach\AiKeysAdminController;
use App\Http\Controllers\Api\V1\Admin\DashboardStatsController;
use App\Http\Controllers\Api\V1\Admin\DestroyIpAllowlistEntryController;
use App\Http\Controllers\Api\V1\Admin\DestroyRoleController;
use App\Http\Controllers\Api\V1\Admin\ListAuditLogController;
use App\Http\Controllers\Api\V1\Admin\ListElevationsController;
use App\Http\Controllers\Api\V1\Admin\ListIpAllowlistEntriesController;
use App\Http\Controllers\Api\V1\Admin\ListPermissionsController;
use App\Http\Controllers\Api\V1\Admin\ListRoleOptionsController;
use App\Http\Controllers\Api\V1\Admin\ListRolesController;
use App\Http\Controllers\Api\V1\Admin\RestoreIpAllowlistEntryController;
use App\Http\Controllers\Api\V1\Admin\RestoreRoleController;
use App\Http\Controllers\Api\V1\Admin\RevokeElevationController;
use App\Http\Controllers\Api\V1\Admin\Site\SiteScriptsAdminController;
use App\Http\Controllers\Api\V1\Admin\StoreIpAllowlistEntryController;
use App\Http\Controllers\Api\V1\Admin\StoreRoleController;
use App\Http\Controllers\Api\V1\Admin\UpdateRolePermissionsController;
use App\Http\Controllers\Api\V1\Admin\Users\BlockUserController;
use App\Http\Controllers\Api\V1\Admin\Users\BulkDestroyUsersController;
use App\Http\Controllers\Api\V1\Admin\Users\BulkReactivateUsersController;
use App\Http\Controllers\Api\V1\Admin\Users\BulkSuspendUsersController;
use App\Http\Controllers\Api\V1\Admin\Users\DestroyUserController;
use App\Http\Controllers\Api\V1\Admin\Users\DisableUserTwoFactorController;
use App\Http\Controllers\Api\V1\Admin\Users\ExportUserDataController;
use App\Http\Controllers\Api\V1\Admin\Users\GrantElevationController;
use App\Http\Controllers\Api\V1\Admin\Users\ListUsersController;
use App\Http\Controllers\Api\V1\Admin\Users\ReactivateUserController;
use App\Http\Controllers\Api\V1\Admin\Users\ResetUserPasswordController;
use App\Http\Controllers\Api\V1\Admin\Users\RestoreUserController;
use App\Http\Controllers\Api\V1\Admin\Users\RevokeUserSessionsController;
use App\Http\Controllers\Api\V1\Admin\Users\SetUserPasswordController;
use App\Http\Controllers\Api\V1\Admin\Users\ShowUserController;
use App\Http\Controllers\Api\V1\Admin\Users\StoreUserController;
use App\Http\Controllers\Api\V1\Admin\Users\SuspendUserController;
use App\Http\Controllers\Api\V1\Admin\Users\UpdateUserController;
use App\Http\Controllers\Api\V1\Admin\Users\UpdateUserPermissionsController;
use App\Http\Controllers\Api\V1\Admin\Users\UpdateUserRolesController;
use App\Http\Controllers\Api\V1\Admin\Users\VerifyUserEmailController;
use App\Http\Controllers\Api\V1\Auth\ConfirmPasswordController;
use App\Http\Controllers\Api\V1\Auth\ConfirmTwoFactorAuthenticationController;
use App\Http\Controllers\Api\V1\Auth\DisableTwoFactorAuthenticationController;
use App\Http\Controllers\Api\V1\Auth\EnableTwoFactorAuthenticationController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\GoogleSignInController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\PasskeyConfirmationController;
use App\Http\Controllers\Api\V1\Auth\PasskeyConfirmationOptionsController;
use App\Http\Controllers\Api\V1\Auth\PasskeyDestroyController;
use App\Http\Controllers\Api\V1\Auth\PasskeyLoginController;
use App\Http\Controllers\Api\V1\Auth\PasskeyLoginOptionsController;
use App\Http\Controllers\Api\V1\Auth\PasskeyRegistrationController;
use App\Http\Controllers\Api\V1\Auth\PasskeyRegistrationOptionsController;
use App\Http\Controllers\Api\V1\Auth\PasswordConfirmationStatusController;
use App\Http\Controllers\Api\V1\Auth\RegenerateTwoFactorRecoveryCodesController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\RequestMagicLinkController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Auth\SendEmailVerificationNotificationController;
use App\Http\Controllers\Api\V1\Auth\StartImpersonationController;
use App\Http\Controllers\Api\V1\Auth\StopImpersonationController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorQrCodeController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorRecoveryCodesController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorSecretKeyController;
use App\Http\Controllers\Api\V1\Notifications\DestroyNotificationController;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\MarkAllNotificationsReadController;
use App\Http\Controllers\Api\V1\Notifications\MarkNotificationReadController;
use App\Http\Controllers\Api\V1\Notifications\UnreadNotificationCountController;
use App\Http\Controllers\Api\V1\Profile\DeleteAvatarController;
use App\Http\Controllers\Api\V1\Profile\RegisterDeviceTokenController;
use App\Http\Controllers\Api\V1\Profile\UnregisterDeviceTokenController;
use App\Http\Controllers\Api\V1\Profile\UpdateAvatarController;
use App\Http\Controllers\Api\V1\Profile\UpdatePasswordController;
use App\Http\Controllers\Api\V1\Profile\UpdateProfileController;
use App\Http\Controllers\Api\V1\Sessions\ListSessionsController;
use App\Http\Controllers\Api\V1\Sessions\RevokeOtherSessionsController;
use App\Http\Controllers\Api\V1\Sessions\RevokeSessionController;
use App\Http\Controllers\Api\V1\Settings\DeleteDarkLogoController;
use App\Http\Controllers\Api\V1\Settings\DeleteFaviconController;
use App\Http\Controllers\Api\V1\Settings\DeleteLogoController;
use App\Http\Controllers\Api\V1\Settings\ListModulesController;
use App\Http\Controllers\Api\V1\Settings\PublicSettingsController;
use App\Http\Controllers\Api\V1\Settings\ShowRoleLayoutsController;
use App\Http\Controllers\Api\V1\Settings\ShowSettingsController;
use App\Http\Controllers\Api\V1\Settings\TestCommunicationChannelController;
use App\Http\Controllers\Api\V1\Settings\UpdateDarkLogoController;
use App\Http\Controllers\Api\V1\Settings\UpdateFaviconController;
use App\Http\Controllers\Api\V1\Settings\UpdateLogoController;
use App\Http\Controllers\Api\V1\Settings\UpdateModuleController;
use App\Http\Controllers\Api\V1\Settings\UpdateRoleLayoutsController;
use App\Http\Controllers\Api\V1\Settings\UpdateSettingsController;
use App\Http\Controllers\Api\V1\Site\SiteScriptsController;
use App\Http\Controllers\Api\V1\SocialAccounts\ListSocialAccountsController;
use App\Http\Controllers\Api\V1\SocialAccounts\UnlinkSocialAccountController;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {
    Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
        // Through UserResource, not the bare model — Flutter/API clients need
        // the same ability flags (Section 2 — "one function used by both")
        // the web frontend gets via the Inertia shared `auth.user` prop.
        return new UserResource($request->user());
    })->name('user');

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('/login', LoginController::class)
            ->middleware('throttle:login')
            ->name('login');

        Route::get('/google/config', [GoogleSignInController::class, 'config'])->name('google.config');

        Route::post('/google', GoogleSignInController::class)
            ->middleware('throttle:social')
            ->name('google');

        Route::post('/register', RegisterController::class)
            ->middleware('throttle:register')
            ->name('register');

        Route::post('/logout', LogoutController::class)
            ->middleware('auth:sanctum')
            ->name('logout');

        Route::post('/two-factor-challenge', TwoFactorChallengeController::class)
            ->middleware('throttle:two-factor')
            ->name('two-factor-challenge');

        Route::post('/forgot-password', ForgotPasswordController::class)
            ->middleware('throttle:password-reset')
            ->name('forgot-password');

        Route::post('/reset-password', ResetPasswordController::class)
            ->middleware('throttle:password-reset')
            ->name('reset-password');

        Route::post('/magic-link', RequestMagicLinkController::class)
            ->middleware('throttle:magic-link')
            ->name('magic-link.request');

        // NOT the GET completion route (visited by clicking the emailed
        // link) — same reasoning as email verification: it needs a session
        // regardless of Referer, so it lives under `web` (routes/auth.php).

        // NOT {provider}/redirect or {provider}/callback — both are raw
        // browser navigations sharing a session-bound `state` value, so they
        // live under `web` too (routes/auth.php).

        Route::middleware('auth:sanctum')->prefix('email')->name('email.')->group(function (): void {
            Route::post('/verification-notification', SendEmailVerificationNotificationController::class)
                ->middleware('throttle:6,1')
                ->name('verification-notification');

            // NOT the GET /verify/{id}/{hash} completion route — that's a link
            // clicked from a real email client, which typically sends no
            // Referer at all. EnsureFrontendRequestsAreStateful requires one
            // to load a session (see routes/auth.php), so this route lives
            // under the plain `web` group instead, where a session is always
            // available regardless of Referer.
        });

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/confirm-password', ConfirmPasswordController::class)
                ->name('confirm-password');

            Route::get('/confirmed-password-status', PasswordConfirmationStatusController::class)
                ->name('confirmed-password-status');
        });

        Route::middleware('auth:sanctum')->prefix('impersonate')->name('impersonate.')->group(function (): void {
            Route::post('/stop', StopImpersonationController::class)->name('stop');

            Route::middleware('can:core.users.impersonate')->post('/{user}', StartImpersonationController::class)->name('start');
        });

        Route::middleware(['auth:sanctum', 'api.password.confirm'])->prefix('two-factor')->name('two-factor.')->group(function (): void {
            Route::post('/', EnableTwoFactorAuthenticationController::class)->name('enable');
            Route::delete('/', DisableTwoFactorAuthenticationController::class)->name('disable');
            Route::post('/confirm', ConfirmTwoFactorAuthenticationController::class)->name('confirm');
            Route::get('/qr-code', TwoFactorQrCodeController::class)->name('qr-code');
            Route::get('/secret-key', TwoFactorSecretKeyController::class)->name('secret-key');
            Route::get('/recovery-codes', TwoFactorRecoveryCodesController::class)->name('recovery-codes');
            Route::post('/recovery-codes', RegenerateTwoFactorRecoveryCodesController::class)->name('recovery-codes.regenerate');
        });

        Route::prefix('passkeys')->name('passkeys.')->group(function (): void {
            Route::get('/login/options', PasskeyLoginOptionsController::class)
                ->middleware('throttle:passkeys')
                ->name('login-options');

            Route::post('/login', PasskeyLoginController::class)
                ->middleware('throttle:passkeys')
                ->name('login');

            Route::middleware('auth:sanctum')->group(function (): void {
                Route::get('/confirm/options', PasskeyConfirmationOptionsController::class)
                    ->middleware('throttle:passkeys')
                    ->name('confirm-options');

                Route::post('/confirm', PasskeyConfirmationController::class)
                    ->middleware('throttle:passkeys')
                    ->name('confirm');

                Route::middleware('api.password.confirm')->group(function (): void {
                    Route::get('/options', PasskeyRegistrationOptionsController::class)
                        ->middleware('throttle:passkeys')
                        ->name('registration-options');

                    Route::post('/', PasskeyRegistrationController::class)
                        ->middleware('throttle:passkeys')
                        ->name('store');

                    Route::delete('/{passkey}', PasskeyDestroyController::class)
                        ->name('destroy');
                });
            });
        });
    });

    Route::middleware('auth:sanctum')->prefix('profile')->name('profile.')->group(function (): void {
        Route::put('/', UpdateProfileController::class)->name('update');
        Route::put('/password', UpdatePasswordController::class)->name('password.update');
        Route::post('/avatar', UpdateAvatarController::class)->name('avatar.update');
        Route::delete('/avatar', DeleteAvatarController::class)->name('avatar.destroy');
        Route::post('/device-tokens', RegisterDeviceTokenController::class)->name('device-tokens.store');
        Route::delete('/device-tokens', UnregisterDeviceTokenController::class)->name('device-tokens.destroy');
    });

    Route::middleware('auth:sanctum')->prefix('notifications')->name('notifications.')->group(function (): void {
        Route::get('/', ListNotificationsController::class)->name('index');
        Route::get('/unread-count', UnreadNotificationCountController::class)->name('unread-count');
        Route::patch('/read-all', MarkAllNotificationsReadController::class)->name('read-all');
        Route::patch('/{notification}/read', MarkNotificationReadController::class)->name('read');
        Route::delete('/{notification}', DestroyNotificationController::class)->name('destroy');
    });

    // Scripts pasted in the admin (a chat widget, analytics) that the customer website adds to its pages.
    Route::get('site-scripts', SiteScriptsController::class)->middleware('throttle:120,1')->name('site-scripts.index');
    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:core.site_scripts.manage'])->prefix('admin/site-scripts')->name('admin.site-scripts.')->group(function (): void {
        Route::get('/', [SiteScriptsAdminController::class, 'index'])->name('index');
        Route::post('/', [SiteScriptsAdminController::class, 'store'])->middleware('api.password.confirm')->name('store');
        Route::patch('{siteScript}', [SiteScriptsAdminController::class, 'update'])->middleware('api.password.confirm')->name('update');
        Route::delete('{siteScript}', [SiteScriptsAdminController::class, 'destroy'])->name('destroy');
    });

    // Admin > AI: several keys per AI provider, used in turn (a key that reaches its limit rests).
    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:coach.settings.manage'])->prefix('admin/ai-keys')->name('admin.ai-keys.')->group(function (): void {
        Route::get('/', [AiKeysAdminController::class, 'index'])->name('index');
        Route::post('/', [AiKeysAdminController::class, 'store'])->middleware('api.password.confirm')->name('store');
        Route::patch('{aiKey}', [AiKeysAdminController::class, 'update'])->name('update');
        Route::delete('{aiKey}', [AiKeysAdminController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('auth:sanctum')->prefix('sessions')->name('sessions.')->group(function (): void {
        Route::get('/', ListSessionsController::class)->name('index');
        Route::post('/revoke-others', RevokeOtherSessionsController::class)->name('revoke-others');
        Route::delete('/{id}', RevokeSessionController::class)->name('destroy');
    });

    Route::middleware('auth:sanctum')->prefix('social-accounts')->name('social-accounts.')->group(function (): void {
        Route::get('/', ListSocialAccountsController::class)->name('index');
        Route::delete('/{id}', UnlinkSocialAccountController::class)->name('destroy');
    });

    Route::prefix('settings')->name('settings.')->group(function (): void {
        // Safe to expose to a signed-out browser — the guest auth pages
        // need the logo and the reCAPTCHA site key (not a secret; it's
        // meant to be embedded in public frontend JS).
        Route::get('/public', PublicSettingsController::class)->name('public');

        // No blanket settings permission: every settings page has its own
        // (config/permissions.php, 'Settings'). GET/PUT / only ever return or
        // accept the groups the caller's permissions cover (SettingsService),
        // and each dedicated endpoint below names the permission it needs.
        Route::middleware('auth:sanctum')->prefix('system')->name('system.')->group(function (): void {
            Route::get('/', ShowSettingsController::class)->name('index');
            Route::put('/', UpdateSettingsController::class)->name('update');

            Route::middleware('can:core.branding.manage')->group(function (): void {
                Route::post('/logo', UpdateLogoController::class)->name('logo.update');
                Route::delete('/logo', DeleteLogoController::class)->name('logo.destroy');
                Route::post('/logo-dark', UpdateDarkLogoController::class)->name('logo-dark.update');
                Route::delete('/logo-dark', DeleteDarkLogoController::class)->name('logo-dark.destroy');
                Route::post('/favicon', UpdateFaviconController::class)->name('favicon.update');
                Route::delete('/favicon', DeleteFaviconController::class)->name('favicon.destroy');
            });

            // Authorised inside the controller — the email test is reachable from
            // both the Mail and the Communications pages.
            Route::post('/communications/{channel}/test', TestCommunicationChannelController::class)->middleware('throttle:10,1')->name('communications.test');

            Route::middleware('can:core.modules.manage')->group(function (): void {
                Route::get('/modules', ListModulesController::class)->name('modules.index');
                Route::put('/modules/{module}', UpdateModuleController::class)->name('modules.update');
            });

            Route::middleware('can:core.appearance.manage')->group(function (): void {
                Route::get('/layouts', ShowRoleLayoutsController::class)->name('layouts.index');
                Route::put('/layouts', UpdateRoleLayoutsController::class)->name('layouts.update');
            });
        });
    });

    Route::middleware(['auth:sanctum', 'can:core.audit.view', 'ip.allowlist'])->get('admin/audit-log', ListAuditLogController::class)->name('admin.audit-log.index');

    Route::middleware(['auth:sanctum', 'can:core.dashboard.view_overview', 'ip.allowlist'])->get('admin/dashboard-stats', DashboardStatsController::class)->name('admin.dashboard-stats');

    // Every route below is gated by a specific permission rather than the
    // old blanket `manage-users` role check — Gate::before still grants
    // super-admin/level1 every one of these unconditionally (nothing
    // changes for them), but now anyone else can also be granted just the
    // specific permissions they need, via a role or directly (Section
    // 6.3/6.11 — "the whole system is permissions configured").
    // `ip.allowlist` (Section 6.7) is a no-op for super-admin/level1 and
    // for anyone while the allowlist is empty — it only ever restricts a
    // helpdesk-tier session.
    // The role names an admin can assign or filter by — including custom ones.
    Route::middleware(['auth:sanctum', 'ip.allowlist'])->get('admin/role-options', ListRoleOptionsController::class)->name('admin.role-options');

    Route::middleware(['auth:sanctum', 'ip.allowlist'])->prefix('admin/users')->name('admin.users.')->group(function (): void {
        Route::get('/', ListUsersController::class)->middleware('can:core.users.view')->name('index');
        Route::get('/{user}', ShowUserController::class)->middleware('can:core.users.view')->withTrashed()->name('show');
        Route::get('/{user}/export', ExportUserDataController::class)->middleware('can:core.users.export')->withTrashed()->name('export');
        Route::post('/', StoreUserController::class)->middleware('can:core.users.create')->name('store');
        Route::post('/bulk-suspend', BulkSuspendUsersController::class)->middleware('can:core.users.moderate')->name('bulk-suspend');
        Route::post('/bulk-reactivate', BulkReactivateUsersController::class)->middleware('can:core.users.moderate')->name('bulk-reactivate');
        Route::post('/bulk-delete', BulkDestroyUsersController::class)->middleware(['can:core.users.delete', 'api.password.confirm'])->name('bulk-delete');
        Route::patch('/{user}', UpdateUserController::class)->middleware('can:core.users.update')->name('update');
        Route::delete('/{user}', DestroyUserController::class)->middleware(['can:core.users.delete', 'api.password.confirm'])->name('destroy');
        Route::post('/{user}/suspend', SuspendUserController::class)->middleware('can:core.users.moderate')->name('suspend');
        Route::post('/{user}/block', BlockUserController::class)->middleware('can:core.users.block')->name('block');
        Route::post('/{user}/reactivate', ReactivateUserController::class)->middleware('can:core.users.moderate')->name('reactivate');
        Route::post('/{user}/reset-password', ResetUserPasswordController::class)->middleware('can:core.users.moderate')->name('reset-password');
        Route::post('/{user}/restore', RestoreUserController::class)->middleware('can:core.users.delete')->withTrashed()->name('restore');
        Route::put('/{user}/password', SetUserPasswordController::class)->middleware(['can:core.users.set_password', 'api.password.confirm'])->name('password.set');
        Route::post('/{user}/verify-email', VerifyUserEmailController::class)->middleware('can:core.users.moderate')->name('verify-email');
        Route::post('/{user}/sessions/revoke', RevokeUserSessionsController::class)->middleware('can:core.users.moderate')->name('sessions.revoke');
        Route::delete('/{user}/two-factor', DisableUserTwoFactorController::class)->middleware(['can:core.users.disable_2fa', 'api.password.confirm'])->name('two-factor.disable');
        Route::patch('/{user}/roles', UpdateUserRolesController::class)->middleware('can:core.users.manage_roles')->name('roles.update');
        Route::patch('/{user}/permissions', UpdateUserPermissionsController::class)->middleware('can:core.roles.manage')->name('permissions.update');
        Route::post('/{user}/elevate', GrantElevationController::class)->middleware('can:core.users.elevate')->name('elevate');
    });

    // Just-in-time elevation (Section 6.3) — admin-only, same authority
    // level as the rest of admin/users, so it isn't split by the
    // core.users.view/users.moderate helpdesk permissions above.
    Route::middleware(['auth:sanctum', 'can:core.elevations.manage', 'ip.allowlist'])->prefix('admin/elevations')->name('admin.elevations.')->group(function (): void {
        Route::get('/', ListElevationsController::class)->name('index');
        Route::post('/{elevation}/revoke', RevokeElevationController::class)->name('revoke');
    });

    // Managing the allowlist itself is full-admin-only (super-admin/level1
    // always bypass `ip.allowlist`, so this can't lock its own managers out).
    Route::middleware(['auth:sanctum', 'can:core.ip_allowlist.manage', 'ip.allowlist'])->prefix('admin/ip-allowlist')->name('admin.ip-allowlist.')->group(function (): void {
        Route::get('/', ListIpAllowlistEntriesController::class)->name('index');
        Route::post('/', StoreIpAllowlistEntryController::class)->name('store');
        Route::delete('/{entry}', DestroyIpAllowlistEntryController::class)->name('destroy');
        Route::post('/{entry}/restore', RestoreIpAllowlistEntryController::class)->withTrashed()->name('restore');
    });

    // Roles & permissions management (Section 6.3) — permissions
    // themselves are system-defined (config/permissions.php,
    // PermissionSeeder) and never created through this API; what these
    // routes manage is which role or user has which existing permission.
    Route::middleware(['auth:sanctum', 'can:core.roles.manage', 'ip.allowlist'])->prefix('admin')->group(function (): void {
        Route::get('/permissions', ListPermissionsController::class)->name('admin.permissions.index');

        Route::prefix('roles')->name('admin.roles.')->group(function (): void {
            Route::get('/', ListRolesController::class)->name('index');
            Route::post('/', StoreRoleController::class)->name('store');
            Route::delete('/{role}', DestroyRoleController::class)->name('destroy');
            Route::post('/{role}/restore', RestoreRoleController::class)->withTrashed()->name('restore');
            Route::patch('/{role}/permissions', UpdateRolePermissionsController::class)->name('permissions.update');
        });
    });
});
