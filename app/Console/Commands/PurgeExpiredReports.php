<?php

namespace App\Console\Commands;

use App\Models\ReportRequest;
use App\Services\Reports\ReportService;
use Illuminate\Console\Command;

class PurgeExpiredReports extends Command
{
    protected $signature = 'reports:purge-expired';

    protected $description = 'Delete generated report files past their retention period';

    public function handle(ReportService $reports): int
    {
        $count = 0;

        ReportRequest::query()->where('status', 'done')->where('expires_at', '<', now())->orderBy('id')->each(function (ReportRequest $r) use ($reports, &$count): void {
            $reports->delete($r);
            $count++;
        });

        $this->info("Purged: {$count}.");

        return self::SUCCESS;
    }
}
