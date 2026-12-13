<?php

namespace App\Console\Commands;

use App\Models\ZimraDevice;
use App\Services\Zimra\ZimraService;
use Illuminate\Console\Command;

class RunZimra extends Command
{
    protected $signature = 'zimra:run';

    protected $description = 'Send waiting receipts to ZIMRA, fiscalise invoices that were missed, and close fiscal days that are due';

    public function handle(ZimraService $zimra): int
    {
        ZimraDevice::query()->withoutGlobalScopes()->where('status', 'registered')->where('mode', '!=', 'off')->each(fn (ZimraDevice $d) => $zimra->maintain($d));

        return self::SUCCESS;
    }
}
