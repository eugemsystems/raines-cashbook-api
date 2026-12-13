<?php

namespace App\Services\Fx;

use App\Models\FxRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Pulls the day's rates from the provider for every currency the platform actually holds. */
class FxRefresher
{
    public const CACHE_KEY = 'fx:last-refresh';

    public function __construct(private readonly FxRateProvider $provider) {}

    /** @return int number of rates stored */
    public function refresh(): int
    {
        $base = strtoupper((string) config('fx.base', 'USD'));
        $wanted = array_values(array_diff($this->currencies(), [$base]));

        if ($wanted === []) {
            Cache::forever(self::CACHE_KEY, ['at' => now()->toIso8601String(), 'ok' => true, 'stored' => 0]);

            return 0;
        }

        try {
            $rates = $this->provider->latest($base);
        } catch (\Throwable $e) {
            Cache::forever(self::CACHE_KEY, ['at' => now()->toIso8601String(), 'ok' => false, 'error' => $e->getMessage()]);

            throw $e;
        }

        $stored = 0;

        DB::transaction(function () use ($rates, $wanted, $base, &$stored): void {
            foreach ($wanted as $quote) {
                if (! isset($rates[$quote])) {
                    continue;
                }

                $row = FxRate::query()->whereDate('rate_date', today()->toDateString())->where('base', $base)->where('quote', $quote)->where('source', 'provider')->first()
                    ?? new FxRate(['rate_date' => today()->toDateString(), 'base' => $base, 'quote' => $quote, 'source' => 'provider']);
                $row->rate = $rates[$quote];
                $row->save();
                $stored++;
            }
        });

        Cache::forever(self::CACHE_KEY, ['at' => now()->toIso8601String(), 'ok' => true, 'stored' => $stored, 'missing' => array_values(array_diff($wanted, array_keys($rates)))]);

        return $stored;
    }

    /** @return list<string> */
    private function currencies(): array
    {
        $codes = DB::table('money_accounts')->whereNull('deleted_at')->distinct()->pluck('currency')->all();
        $codes = array_merge($codes, DB::table('businesses')->distinct()->pluck('currency')->all());

        return array_values(array_unique(array_filter(array_map('strtoupper', $codes))));
    }
}
