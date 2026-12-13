<?php

namespace App\Modules\Ai;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `ai-assist` module is on (config/modules.php). */
class AiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/ai.php'));
    }
}
