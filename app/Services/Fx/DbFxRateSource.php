<?php

namespace App\Services\Fx;

use App\Models\FxRate;
use Carbon\CarbonInterface;

/**
 * Reference rates from the `fx_rates` table (admin overrides first, then the provider feed). Tries the direct pair, the
 * inverse pair, then a cross through the platform base currency. Provider rows older than `fx.max_age_days` are not used.
 */
class DbFxRateSource implements FxRateSource
{
    public function rate(string $from, string $to, CarbonInterface $date): ?string
    {
        return $this->lookup($from, $to, $date)['rate'] ?? null;
    }

    /** @return array{rate: numeric-string, source: string, rate_date: string, via: string|null}|null */
    public function lookup(string $from, string $to, CarbonInterface $date): ?array
    {
        $direct = $this->pair($from, $to, $date);

        if ($direct !== null) {
            return $direct + ['via' => null];
        }

        $base = strtoupper((string) config('fx.base', 'USD'));

        if ($from === $base || $to === $base) {
            return null;
        }

        $a = $this->pair($from, $base, $date);
        $b = $this->pair($base, $to, $date);

        if ($a === null || $b === null) {
            return null;
        }

        return [
            'rate' => bcmul($a['rate'], $b['rate'], 10), 'source' => $a['source'] === $b['source'] ? $a['source'] : 'mixed',
            'rate_date' => min($a['rate_date'], $b['rate_date']), 'via' => $base,
        ];
    }

    /** @return array{rate: numeric-string, source: string, rate_date: string}|null */
    private function pair(string $from, string $to, CarbonInterface $date): ?array
    {
        $oldest = $date->copy()->subDays((int) config('fx.max_age_days', 7))->toDateString();

        $row = FxRate::query()->where('base', $from)->where('quote', $to)->whereDate('rate_date', '<=', $date->toDateString())
            ->where(fn ($q) => $q->where('source', 'admin')->orWhereDate('rate_date', '>=', $oldest))
            ->orderByDesc('rate_date')->orderByRaw("case source when 'admin' then 0 else 1 end")->first();

        $raw = $row === null ? '' : (string) $row->rate;

        if ($row !== null && is_numeric($raw) && (float) $raw > 0) {
            return ['rate' => bcadd($raw, '0', 10), 'source' => $row->source, 'rate_date' => $row->rate_date->toDateString()];
        }

        $inverse = FxRate::query()->where('base', $to)->where('quote', $from)->whereDate('rate_date', '<=', $date->toDateString())
            ->where(fn ($q) => $q->where('source', 'admin')->orWhereDate('rate_date', '>=', $oldest))
            ->orderByDesc('rate_date')->orderByRaw("case source when 'admin' then 0 else 1 end")->first();

        $rawInverse = $inverse === null ? '' : (string) $inverse->rate;

        if ($inverse !== null && is_numeric($rawInverse) && (float) $rawInverse > 0) {
            return ['rate' => bcdiv('1', $rawInverse, 10), 'source' => $inverse->source, 'rate_date' => $inverse->rate_date->toDateString()];
        }

        return null;
    }
}
