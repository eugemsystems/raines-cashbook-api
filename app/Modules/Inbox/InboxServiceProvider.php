<?php

namespace App\Modules\Inbox;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `inbox` module is on (config/modules.php). */
class InboxServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/inbox.php'));
    }
}
