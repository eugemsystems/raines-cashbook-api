<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Makes the DB-backed settings (build plan, Section 9) actually take
 * effect: every request, before anything else runs, each configured
 * setting overrides the matching Laravel config value it stands in for.
 * Mail and Socialite both read their config lazily at point-of-use, so
 * overriding here — early in the request, before routing — is enough;
 * there's nothing to keep in sync afterward.
 */
class SettingsServiceProvider extends ServiceProvider
{
    /**
     * Symfony Mailer only understands the schemes `smtp` and `smtps`, but
     * admins naturally type the older names — `tls`/`starttls` (explicit
     * STARTTLS on a plain port, i.e. `smtp`) and `ssl` (implicit TLS, i.e.
     * `smtps`). Anything else passes through untouched.
     */
    public static function mailScheme(string $value): string
    {
        return match (strtolower(trim($value))) {
            'tls', 'starttls' => 'smtp',
            'ssl' => 'smtps',
            default => strtolower(trim($value)),
        };
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // A queue worker boots once and then runs for hours — without this it
        // would keep sending mail with whatever settings it started with, long
        // after an admin changed them. Re-read the saved values (and drop the
        // cached mail transport) before every job. Registered before the
        // table check below: applyOverrides() already tolerates a missing table.
        Queue::before(function (): void {
            $this->applyOverrides();
            Mail::purge();
        });

        // Guards fresh installs and `migrate` itself, before this table exists.
        if (! Schema::hasTable('settings')) {
            return;
        }

        $this->applyOverrides();
    }

    /**
     * Config values as they were before any saved setting overrode them, so a
     * setting an admin later CLEARS goes back to its .env value instead of
     * lingering in a long-running process.
     *
     * @var array<string, mixed>
     */
    private static array $originals = [];

    public function applyOverrides(): void
    {
        try {
            $settings = Setting::allCached();
        } catch (Throwable) {
            // A settings lookup must never be able to take the whole app
            // down — worst case, config just falls back to its .env values.
            return;
        }

        foreach (config('settings.definitions') as $key => $definition) {
            $configKey = $definition['config'];

            if ($configKey === null) {
                continue;
            }

            $value = $settings->get($key);

            if ($value === null || $value === '') {
                // Only undo an override made earlier; otherwise leave the configured value alone.
                if (array_key_exists($configKey, self::$originals)) {
                    config([$configKey => self::$originals[$configKey]]);
                    unset(self::$originals[$configKey]);
                }

                continue;
            }

            if (! array_key_exists($configKey, self::$originals)) {
                self::$originals[$configKey] = config($configKey);
            }

            config([$configKey => $key === 'mail.encryption' ? self::mailScheme($value) : $value]);
        }

        // The default mailer stays "log" until real SMTP credentials exist —
        // otherwise the config above would be set on a mailer nothing sends through.
        self::$originals['mail.default'] ??= config('mail.default');
        config(['mail.default' => filled($settings->get('mail.host')) ? 'smtp' : self::$originals['mail.default']]);
    }
}
