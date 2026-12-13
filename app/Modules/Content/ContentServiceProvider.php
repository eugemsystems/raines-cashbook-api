<?php

namespace App\Modules\Content;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `content` module is on (config/modules.php). */
class ContentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/content.php'));
    }
}
