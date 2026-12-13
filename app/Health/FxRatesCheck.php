<?php

namespace App\Health;

use App\Models\FxRate;
use App\Services\Fx\FxRefresher;
use Illuminate\Support\Facades\Cache;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/** Warns when exchange rates have not been refreshed (only once a provider is configured). */
class FxRatesCheck extends Check
{
    public function run(): Result
    {
        $result = Result::make();

        if ((string) config('fx.provider.url') === '') {
            return $result->ok('No FX provider configured.');
        }

        $last = Cache::get(FxRefresher::CACHE_KEY);

        if (is_array($last) && ($last['ok'] ?? true) === false) {
            return $result->failed('The last FX refresh failed: '.($last['error'] ?? 'unknown error'));
        }

        $newest = FxRate::query()->where('source', 'provider')->max('rate_date');

        if ($newest === null || now()->diffInDays($newest, true) > (int) config('fx.stale_after_days', 3)) {
            return $result->warning('Exchange rates are stale'.($newest === null ? ' (none stored).' : " (newest is from {$newest})."));
        }

        return $result->ok('Exchange rates are fresh.');
    }
}
