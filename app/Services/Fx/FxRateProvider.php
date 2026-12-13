<?php

namespace App\Services\Fx;

/** A live source of exchange rates for fx:refresh. */
interface FxRateProvider
{
    /**
     * Latest rates for one unit of `$base`.
     *
     * @return array<string, string> quote currency => rate (numeric strings)
     *
     * @throws \RuntimeException when the provider cannot be reached or answers nonsense
     */
    public function latest(string $base): array;
}
