<?php

namespace App\Providers;

use App\Models\Setting;
use App\Models\User;
use App\Services\Cashbooks\LedgerAggregates;
use App\Services\ElevationService;
use App\Services\Fx\DbFxRateSource;
use App\Services\Fx\FxRateProvider;
use App\Services\Fx\HttpFxRateProvider;
use App\Services\FxService;
use App\Services\ModuleManager;
use App\Services\Rules\RuleEngine;
use App\Support\Tenancy\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Which business the code is acting for (BelongsToBusiness reads it). Scoped, not singleton,
        // so a queue worker / Octane process can never carry one request's tenant into the next.
        $this->app->scoped(CurrentBusiness::class);

        // Reference rates come from the fx_rates table (admin overrides, then the provider feed written by fx:refresh).
        $this->app->bind(FxRateProvider::class, HttpFxRateProvider::class);
        $this->app->singleton(RuleEngine::class);
        $this->app->singleton(LedgerAggregates::class);
        $this->app->singleton(FxService::class, fn (): FxService => new FxService([new DbFxRateSource]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureEmailVerification();
        $this->configurePulse();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Only `super-admin` bypasses permission checks. A user with an active
     * just-in-time elevation (build plan Section 6.3) additionally holds the
     * permissions of the one role it lends — nothing more — checked live
     * against `elevated_roles` so a revocation or expiry applies immediately. Every other role,
     * `level1` included, is an ordinary editable role: it can only do what
     * its assigned `core.*` permissions allow (spatie auto-registers a Gate
     * per permission name, so routes just use `can:core.users.view` etc.).
     *
     * This only skips RBAC gates — MFA enforcement and step-up auth
     * middleware still apply for destructive actions.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(function (User $user, string $ability): ?true {
            if ($user->hasRole('super-admin')) {
                return true;
            }

            return in_array($ability, app(ElevationService::class)->elevatedPermissions($user), true) ? true : null;
        });
    }

    /**
     * Point the verification email's link at /api/v1/auth/email/verify
     * instead of Fortify's (now-unused) verification.verify route.
     *
     * No listener is registered for sending it: the framework already listens
     * for `Registered`, and adding a second one sent every new account two copies.
     * App listeners (NotifyOnNewDeviceLogin) are auto-discovered.
     */
    protected function configureEmailVerification(): void
    {
        VerifyEmail::createUrlUsing(fn (User $user): string => URL::temporarySignedRoute(
            'v1.auth.email.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        ));
    }

    /**
     * Laravel/Pulse itself (bootstrap/providers.php registers this app's
     * own providers, including this one, before any package-discovered
     * provider such as Pulse's) reads `pulse.enabled` during ITS OWN
     * boot() to decide whether to wire its recorders — by the time the
     * `monitoring` module's own provider would normally apply this setting
     * (deferred to app()->booted(), see ModuleServiceProvider), Pulse has
     * already made that decision for the request. Applying it here instead,
     * at ordinary boot time, is the only way an admin's toggle actually
     * takes effect.
     */
    protected function configurePulse(): void
    {
        try {
            $enabled = app(ModuleManager::class)->isEnabled('monitoring')
                && Setting::get('monitoring.pulse_enabled', '1') === '1';
        } catch (Throwable) {
            // Settings/modules tables not queryable yet (fresh install
            // before migrations run, or RefreshDatabase mid-test) — leave
            // Pulse's own .env-driven default in place rather than crashing boot.
            return;
        }

        config(['pulse.enabled' => $enabled]);
    }
}
