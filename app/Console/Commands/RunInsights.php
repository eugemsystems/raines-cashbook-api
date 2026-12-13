<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Services\Insights\AnomalyService;
use App\Services\Insights\ForecastService;
use Illuminate\Console\Command;

/** Nightly: scan for anomalies, store forecast snapshots and settle old ones. */
class RunInsights extends Command
{
    protected $signature = 'insights:run {--business= : Only this business (ulid)} {--anomalies : Only the anomaly scan} {--forecast : Only the forecast snapshots}';

    protected $description = 'Run the anomaly detectors and store forecast snapshots.';

    public function handle(AnomalyService $anomalies, ForecastService $forecast): int
    {
        $both = ! $this->option('anomalies') && ! $this->option('forecast');
        $alerts = 0;
        $snaps = 0;
        $q = Business::query()->when($this->option('business'), fn ($w, $u) => $w->where('ulid', $u))->orderBy('id');

        $q->chunkById(100, function ($businesses) use (&$alerts, &$snaps, $anomalies, $forecast, $both): void {
            foreach ($businesses as $b) {
                try {
                    if (($both || $this->option('anomalies'))) {
                        $alerts += $anomalies->scan($b);
                    }

                    if (($both || $this->option('forecast'))) {
                        $forecast->settle($b);
                        $snaps += $forecast->snapshot($b);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        $this->info("New alerts: {$alerts}; forecast snapshots: {$snaps}.");

        return self::SUCCESS;
    }
}
