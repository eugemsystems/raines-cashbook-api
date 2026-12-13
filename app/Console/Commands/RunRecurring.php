<?php

namespace App\Console\Commands;

use App\Services\Recurring\RecurringService;
use Illuminate\Console\Command;

class RunRecurring extends Command
{
    protected $signature = 'recurring:run';

    protected $description = 'Create the entries and transfers that recurring rules have due (safe to run any number of times).';

    public function handle(RecurringService $recurring): int
    {
        $this->info("Created {$recurring->runDue()} occurrence(s).");

        return self::SUCCESS;
    }
}
