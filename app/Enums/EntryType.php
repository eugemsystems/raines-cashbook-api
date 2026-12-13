<?php

namespace App\Enums;

enum EntryType: int
{
    case CashIn = 1;
    case CashOut = 2;

    public static function fromKey(string $key): self
    {
        return match ($key) {
            'in', 'cash_in' => self::CashIn,
            'out', 'cash_out' => self::CashOut,
            default => throw new \ValueError("Unknown entry type {$key}"),
        };
    }

    public function key(): string
    {
        return $this === self::CashIn ? 'in' : 'out';
    }

    /** +1 for money coming in, -1 for money going out. */
    public function sign(): int
    {
        return $this === self::CashIn ? 1 : -1;
    }
}
