<?php

namespace App\Modules\Payments;

use Illuminate\Support\ServiceProvider;

/** Only registered while the `payments` module is on (config/modules.php). */
class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/payments.php'));
    }
}
