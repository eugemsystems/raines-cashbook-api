<?php

namespace App\Modules\Insights;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `insights` module is on (config/modules.php). */
class InsightsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/insights.php'));
    }
}
