<?php

namespace App\Modules\Monitoring;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Sentry\Laravel\ServiceProvider as SentryServiceProvider;
use Spatie\LaravelFlare\FlareServiceProvider;
use Throwable;

/**
 * Only registered by ModuleServiceProvider while the `monitoring` module
 * (config/modules.php) is switched on. Two independent switches:
 *
 * - Pulse (performance): `pulse.enabled` is actually applied from
 *   AppServiceProvider::configurePulse() instead of here — see its docblock
 *   for why (Pulse's own provider reads that config before this one, a
 *   module provider deferred to app()->booted(), ever boots).
 * - Error tracking (Sentry or Flare): both packages are composer-installed
 *   but listed in composer.json's `extra.laravel.dont-discover` so neither
 *   auto-registers; this provider registers only the currently selected one,
 *   and only while error tracking itself is switched on.
 */
class MonitoringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/monitoring.php'));

        $this->registerErrorTrackingProvider();
        $this->defineViewPulseGate();
    }

    private function registerErrorTrackingProvider(): void
    {
        try {
            $enabled = Setting::get('monitoring.error_tracking_enabled') === '1';
            $provider = Setting::get('monitoring.error_tracking_provider', 'flare');
        } catch (Throwable) {
            // Settings table not queryable yet (fresh install/RefreshDatabase
            // mid-test) — default to off rather than crashing boot.
            return;
        }

        if (! $enabled) {
            return;
        }

        $this->app->register($provider === 'sentry' ? SentryServiceProvider::class : FlareServiceProvider::class);
    }

    private function defineViewPulseGate(): void
    {
        Gate::define('viewPulse', fn (User $user): bool => $user->can('monitoring.dashboard.view'));
    }
}
