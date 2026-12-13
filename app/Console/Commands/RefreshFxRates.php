<?php

namespace App\Console\Commands;

use App\Services\Fx\FxRefresher;
use Illuminate\Console\Command;

class RefreshFxRates extends Command
{
    protected $signature = 'fx:refresh';

    protected $description = 'Fetch today\'s exchange rates from the configured provider for the currencies in use.';

    public function handle(FxRefresher $refresher): int
    {
        if ((string) config('fx.provider.url') === '') {
            $this->warn('No FX provider configured (FX_PROVIDER_URL); nothing to refresh.');

            return self::SUCCESS;
        }

        try {
            $this->info("Stored {$refresher->refresh()} rate(s).");
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
