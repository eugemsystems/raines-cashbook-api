<?php

namespace App\Services\Fx;

use Carbon\CarbonInterface;

/**
 * One place an exchange rate can come from (a business's manual override, an
 * admin-published daily reference rate, a live provider…). FxService asks its
 * sources in order and uses the first answer. Sources arrive in later phases
 * (docs/SAAS-BACKEND-PLAN.md §21.1); none are registered in Phase 0.
 */
interface FxRateSource
{
    /**
     * How many units of $to one unit of $from buys on that date, as a
     * decimal string (never a float), or null when this source has no rate.
     *
     * @return string|null a numeric string; FxService re-checks it, so a faulty source cannot corrupt a conversion
     */
    public function rate(string $from, string $to, CarbonInterface $date): ?string;
}
