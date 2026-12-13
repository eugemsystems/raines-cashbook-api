<?php

namespace App\Services;

use App\Services\Fx\FxRateSource;
use App\Services\Fx\FxRateUnavailable;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Carbon\CarbonInterface;

/**
 * Currency conversion. The applied rate is always handed back to the caller so
 * it can be SNAPSHOTTED on the entry/invoice it was used for — a stored amount
 * is never re-converted at a later rate.
 *
 * Phase 0 skeleton: same-currency conversion works (rate 1) and any other pair
 * asks the registered FxRateSource list, first answer wins. The sources
 * (business override, admin reference rate, provider) and the `fx_rates` table
 * arrive in Phases 2/10; until then a cross-currency request fails loudly with
 * FxRateUnavailable instead of inventing a rate.
 */
class FxService
{
    /**
     * @param  iterable<FxRateSource>  $sources  tried in order
     */
    public function __construct(private readonly iterable $sources = []) {}

    /**
     * @return numeric-string
     *
     * @throws FxRateUnavailable
     */
    public function rate(string $from, string $to, ?CarbonInterface $date = null): string
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return '1';
        }

        $date ??= now();

        foreach ($this->sources as $source) {
            $rate = $source->rate($from, $to, $date);

            if ($rate !== null && is_numeric($rate) && bccomp($rate, '0', 10) > 0) {
                return $rate;
            }
        }

        throw FxRateUnavailable::for($from, $to, $date->toDateString());
    }

    /**
     * Converts an amount, rounding half-up to the target currency's decimals.
     *
     * @return array{money: Money, rate: string} the converted amount and the rate that was applied
     *
     * @throws FxRateUnavailable
     */
    public function convert(Money $money, string|Currency $to, ?CarbonInterface $date = null): array
    {
        $to = $to instanceof Currency ? $to : Currency::of($to);

        return $this->convertAtRate($money, $to, $this->rate($money->currency->code, $to->code, $date));
    }

    /**
     * Converts at a rate the caller already has (for example one typed in by the user).
     *
     * @param  numeric-string  $rate
     * @return array{money: Money, rate: string}
     */
    public function convertAtRate(Money $money, Currency $to, string $rate): array
    {
        // minor(from) -> major(from) -> major(to) -> minor(to), all in BCMath, rounded once at the end.
        $major = bcdiv((string) $money->amountMinor, $money->currency->minorPerMajor(), 12);
        $minor = bcmul(bcmul($major, $rate, 12), $to->minorPerMajor(), 12);
        $negative = str_starts_with($minor, '-');
        $rounded = bcadd(bcadd(ltrim($minor, '-'), '0.5', 12), '0', 0);

        return [
            'money' => Money::of((int) ($negative ? '-'.$rounded : $rounded), $to),
            'rate' => $rate,
        ];
    }
}
