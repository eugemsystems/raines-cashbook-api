<?php

namespace App\Modules\Imports;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `imports` module is on (config/modules.php). */
class ImportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/imports.php'));
    }
}
