<?php

namespace App\Modules\Reconciliation;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `reconciliation` module is on (config/modules.php). */
class ReconciliationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/reconciliation.php'));
    }
}
