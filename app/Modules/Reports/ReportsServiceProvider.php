<?php

namespace App\Modules\Reports;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `reports` module is on (config/modules.php). */
class ReportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/reports.php'));
    }
}
