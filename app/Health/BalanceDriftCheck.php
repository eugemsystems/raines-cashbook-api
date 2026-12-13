<?php

namespace App\Health;

use Illuminate\Support\Facades\Cache;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/** Reads the outcome of the nightly `cashbooks:reconcile-balances` run (it is too heavy to repeat every minute). */
class BalanceDriftCheck extends Check
{
    public const CACHE_KEY = 'cashbooks.reconcile.last';

    public function run(): Result
    {
        $last = Cache::get(self::CACHE_KEY);
        $result = Result::make();

        if (! is_array($last)) {
            return $result->warning('The balance reconciliation has not run yet.');
        }

        $result->meta($last)->shortSummary($last['drift'].' drift');

        if ((int) $last['drift'] > 0) {
            return $result->failed("{$last['drift']} book/account balance(s) differed from the ledger at {$last['at']}. Run cashbooks:reconcile-balances --fix after checking.");
        }

        return now()->diffInHours($last['at'], true) > 36 ? $result->warning("The last reconciliation was at {$last['at']}.") : $result->ok();
    }
}
