<?php

namespace App\Modules\Businesses;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `businesses` module
 * (config/modules.php) is switched on.
 */
class BusinessesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/businesses.php'));
    }
}
