<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Notifications\DailySummaryNotification;
use App\Services\Businesses\DailySummaryService;
use App\Services\ModuleManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Throwable;

class SendDailySummaries extends Command
{
    protected $signature = 'summaries:send-daily';

    protected $description = 'Email each owner their day, once their chosen hour has arrived';

    public function handle(DailySummaryService $summaries, ModuleManager $modules): int
    {
        $sent = 0;

        if ($modules->isEnabled('cashbooks')) {
            Business::query()->whereNotNull('daily_summary_hour')->chunkById(100, function ($businesses) use ($summaries, &$sent): void {
                foreach ($businesses as $business) {
                    try {
                        $sent += $this->sendOne($business, $summaries) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e); // one business must not stop the others
                    }
                }
            });
        }

        $this->info("Summaries sent: {$sent}.");

        return self::SUCCESS;
    }

    private function sendOne(Business $business, DailySummaryService $summaries): bool
    {
        $now = Date::now($business->timezone);
        $today = $now->toDateString();

        if ($now->hour < (int) $business->daily_summary_hour) {
            return false;
        }

        // Claims the day first, so that two runs at once cannot both send it.
        $claimed = Business::query()->whereKey($business->id)
            ->where(fn ($q) => $q->whereNull('daily_summary_sent_on')->orWhereDate('daily_summary_sent_on', '<', $today))
            ->toBase()->update(['daily_summary_sent_on' => $today]);

        if ($claimed === 0) {
            return false;
        }

        $owner = $summaries->recipient($business);

        if ($owner === null) {
            return false;
        }

        $summary = $summaries->compose($business, $today);

        if ($summary['quiet'] && $business->daily_summary_skip_quiet) {
            return false;
        }

        $owner->notify(new DailySummaryNotification($summary['subject'], $summary['lines'], $business->ulid));

        return true;
    }
}
