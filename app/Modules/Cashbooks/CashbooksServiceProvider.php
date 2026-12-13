<?php

namespace App\Modules\Cashbooks;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `cashbooks` module
 * (config/modules.php) is switched on.
 */
class CashbooksServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/cashbooks.php'));
    }
}
