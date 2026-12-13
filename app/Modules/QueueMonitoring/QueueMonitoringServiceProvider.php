<?php

namespace App\Modules\QueueMonitoring;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `queue-monitoring`
 * module (config/modules.php) is switched on. No settings of its own — it
 * only reads Pulse's job-throughput data (module `monitoring`), so there's
 * nothing to configure beyond the module on/off switch the Modules list
 * already provides.
 */
class QueueMonitoringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/queue-monitoring.php'));
    }
}
