<?php

namespace App\Services\Cashbooks;

/**
 * Integer tax maths. Rates are basis points (1500 = 15 %). Rounding is half-up
 * on the tax amount; the other side is derived so net + tax always equals gross.
 */
final class TaxCalculator
{
    /**
     * @param  int  $typed  the amount the person entered (minor units, > 0)
     * @param  bool  $inclusive  true when $typed already contains the tax (it is the gross)
     * @return array{gross: int, net: int, tax: int}
     */
    public static function split(int $typed, int $rateBps, bool $inclusive): array
    {
        if ($inclusive) {
            $tax = self::halfUp($typed * $rateBps, 10000 + $rateBps);

            return ['gross' => $typed, 'net' => $typed - $tax, 'tax' => $tax];
        }

        $tax = self::halfUp($typed * $rateBps, 10000);

        return ['gross' => $typed + $tax, 'net' => $typed, 'tax' => $tax];
    }

    private static function halfUp(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }
}
