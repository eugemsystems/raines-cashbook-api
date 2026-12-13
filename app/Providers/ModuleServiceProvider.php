<?php

namespace App\Providers;

use App\Services\ModuleManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Registers the service provider of every ENABLED module (config/modules.php)
 * — a disabled module's provider is never instantiated, so its routes,
 * listeners and bindings don't exist at all and nothing else is affected.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleManager::class);

        // A disabled module's permissions are denied outright — even for
        // super-admin — so switching a module off really does switch it off.
        // Registered here (register phase), NOT in boot(): spatie's own
        // Gate::before grants a permission the user holds, and callbacks run
        // in registration order, so this has to be added before spatie boots
        // or a role-granted module permission would slip through.
        Gate::before(function (mixed $user, string $ability): ?bool {
            $modules = $this->app->make(ModuleManager::class);
            $module = $modules->moduleForAbility($ability);

            return $module !== null && ! $modules->isEnabled($module) ? false : null;
        });
    }

    /**
     * Registering a module's provider needs Eloquent (ModuleManager reads
     * the `settings` table for anything not `always_on`), which only works
     * once Database's own provider has booted and set Model's connection
     * resolver — one step too late for `register()` or an `$app->booting()`
     * callback (both run before any provider's boot()).
     *
     * `$app->booted()` fires once every provider (including Database's) has
     * finished booting, with `$app->isBooted()` already true — so calling
     * `$app->register()` at that point boots the discovered module
     * providers immediately and synchronously, via the same code path
     * Laravel itself uses for a provider registered after boot. This is
     * still well before the router dispatches the request (`BootProviders`
     * is one bootstrapper among several, and routing happens after all of
     * them run).
     */
    public function boot(): void
    {
        $this->app->booted(function (): void {
            foreach ($this->enabledProviders() as $provider) {
                $this->app->register($provider);
            }
        });
    }

    /**
     * @return list<class-string>
     */
    private function enabledProviders(): array
    {
        $providers = [];

        foreach ((array) config('modules.modules') as $key => $definition) {
            $provider = $definition['provider'] ?? null;

            if ($provider === null || ! class_exists($provider)) {
                continue;
            }

            if ($this->isEnabled($key, $definition)) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function isEnabled(string $key, array $definition): bool
    {
        if ($definition['always_on'] ?? false) {
            return true;
        }

        try {
            return $this->app->make(ModuleManager::class)->isEnabled($key);
        } catch (Throwable) {
            // The settings table isn't queryable yet — either a fresh
            // install whose migrations haven't run, or (in tests)
            // RefreshDatabase hasn't migrated yet at this point in the boot
            // cycle. Either way, fall back to the module's own static
            // default rather than treating every module as disabled.
            return (bool) ($definition['default_enabled'] ?? true);
        }
    }
}
