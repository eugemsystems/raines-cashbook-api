<?php

namespace App\Modules\Maintenance;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `maintenance` module
 * (config/modules.php) is switched on — its admin page and toggle API exist
 * only then. `artisan down`/`up` themselves are core Laravel and always
 * work regardless (see routes/maintenance.php).
 */
class MaintenanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/maintenance.php'));
    }
}
