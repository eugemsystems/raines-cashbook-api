<?php

namespace App\Modules\Rules;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `rules` module is on (config/modules.php). */
class RulesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/rules.php'));
    }
}
