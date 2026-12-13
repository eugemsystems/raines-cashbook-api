<?php

namespace App\Modules\Health;

use App\Health\BalanceDriftCheck;
use App\Health\FailedJobsCheck;
use App\Health\FxRatesCheck;
use App\Models\Setting;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Throwable;

/**
 * Only registered by ModuleServiceProvider while the `health` module
 * (config/modules.php) is switched on — its routes, checks and scheduled
 * `health:check` run only then.
 */
class HealthServiceProvider extends ServiceProvider
{
    /**
     * Every check this module can run, keyed by the name an admin picks
     * from in `health.checks` (Settings → System Health).
     *
     * @var array<string, string>
     */
    public const AVAILABLE_CHECKS = [
        'database' => DatabaseCheck::class,
        'cache' => CacheCheck::class,
        'queue' => QueueCheck::class,
        'disk-space' => UsedDiskSpaceCheck::class,
        'failed-jobs' => FailedJobsCheck::class,
        'balance-drift' => BalanceDriftCheck::class,
        'fx-rates' => FxRatesCheck::class,
    ];

    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/health.php'));

        Health::checks($this->enabledChecks());

        Schedule::command('health:check')->everyMinute();
    }

    /**
     * @return list<Check>
     */
    private function enabledChecks(): array
    {
        try {
            $stored = Setting::get('health.checks');
        } catch (Throwable) {
            // The settings table isn't queryable yet (a fresh install whose
            // migrations haven't run, or RefreshDatabase mid-test) — fall
            // back to running every check rather than none at all.
            $stored = null;
        }

        $configured = array_filter(array_map(
            trim(...),
            explode(',', $stored ?? implode(',', array_keys(self::AVAILABLE_CHECKS))),
        ));

        if ($configured === []) {
            $configured = array_keys(self::AVAILABLE_CHECKS);
        }

        $checks = [];

        foreach ($configured as $name) {
            $checkClass = self::AVAILABLE_CHECKS[$name] ?? null;

            if ($checkClass !== null) {
                $checks[] = new $checkClass;
            }
        }

        return $checks;
    }
}
