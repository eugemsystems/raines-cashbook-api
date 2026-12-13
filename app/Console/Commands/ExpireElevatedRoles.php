<?php

namespace App\Console\Commands;

use App\Services\ElevationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Build plan Section 6.3 — bookkeeping only. Authorization already treats
 * an elevation as inactive the instant `expires_at` passes (see
 * ElevationService::hasActiveElevation and AppServiceProvider's
 * Gate::before), so this doesn't gate access; it just closes out the row
 * and records an audit entry for when access actually lapsed.
 */
#[Signature('elevations:expire')]
#[Description('Close out just-in-time elevation grants whose window has passed')]
class ExpireElevatedRoles extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ElevationService $elevation): int
    {
        $count = $elevation->expireDue();

        $this->info("Expired {$count} elevation grant(s).");

        return self::SUCCESS;
    }
}
