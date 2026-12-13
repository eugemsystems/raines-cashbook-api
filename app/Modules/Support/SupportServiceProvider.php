<?php

namespace App\Modules\Support;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `support` module is on (config/modules.php). */
class SupportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/support.php'));
    }
}
