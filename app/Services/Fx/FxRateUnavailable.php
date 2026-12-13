<?php

namespace App\Services\Fx;

use RuntimeException;

class FxRateUnavailable extends RuntimeException
{
    public static function for(string $from, string $to, string $date): self
    {
        return new self("No exchange rate from {$from} to {$to} is available for {$date}.");
    }
}
