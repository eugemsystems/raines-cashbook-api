<?php

namespace App\Health;

use Illuminate\Support\Facades\DB;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Throwable;

/** Failed queue jobs of the last day (imports, webhooks, mail...). */
class FailedJobsCheck extends Check
{
    public function run(): Result
    {
        try {
            $failed = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();
        } catch (Throwable) {
            return Result::make()->warning('The failed jobs table cannot be read.');
        }

        $result = Result::make()->meta(['failed' => $failed])->shortSummary((string) $failed);

        return match (true) {
            $failed === 0 => $result->ok(),
            $failed < 10 => $result->warning("{$failed} job(s) failed in the last 24 hours."),
            default => $result->failed("{$failed} jobs failed in the last 24 hours."),
        };
    }
}
