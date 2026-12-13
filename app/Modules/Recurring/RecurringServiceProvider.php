<?php

namespace App\Modules\Recurring;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `recurring` module is on (config/modules.php). */
class RecurringServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/recurring.php'));
    }
}
