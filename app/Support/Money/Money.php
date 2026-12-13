<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * An amount of money: an integer number of minor units (cents) plus a
 * currency. Never a float. Immutable; arithmetic between two different
 * currencies is refused rather than guessed at (convert through FxService).
 *
 * The amount may be negative (a balance can be); entries themselves are always
 * positive and carry their direction in `type`.
 */
final readonly class Money
{
    public function __construct(public int $amountMinor, public Currency $currency) {}

    public static function of(int $amountMinor, string|Currency $currency): self
    {
        return new self($amountMinor, $currency instanceof Currency ? $currency : Currency::of($currency));
    }

    public static function zero(string|Currency $currency): self
    {
        return self::of(0, $currency);
    }

    /**
     * From a plain decimal string such as "123.45". Use AmountParser for user
     * input that may contain arithmetic.
     *
     * @throws InvalidAmountException
     */
    public static function fromDecimal(string $decimal, string|Currency $currency): self
    {
        $currency = $currency instanceof Currency ? $currency : Currency::of($currency);

        return new self((new AmountParser)->parse($decimal, $currency, allowNonPositive: true), $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor + $other->amountMinor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor - $other->amountMinor, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->amountMinor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amountMinor === 0;
    }

    public function isPositive(): bool
    {
        return $this->amountMinor > 0;
    }

    public function isNegative(): bool
    {
        return $this->amountMinor < 0;
    }

    public function equals(self $other): bool
    {
        return $this->amountMinor === $other->amountMinor && $this->currency->equals($other->currency);
    }

    /** "123.45" — the plain decimal string for this amount, e.g. for the API's `formatted` field. */
    public function toDecimalString(): string
    {
        $exponent = $this->currency->exponent;
        $sign = $this->amountMinor < 0 ? '-' : '';
        $digits = (string) abs($this->amountMinor);

        if ($exponent === 0) {
            return $sign.$digits;
        }

        $digits = str_pad($digits, $exponent + 1, '0', STR_PAD_LEFT);

        return $sign.substr($digits, 0, -$exponent).'.'.substr($digits, -$exponent);
    }

    /**
     * The API representation: clients must never parse `formatted`.
     *
     * @return array{amount_minor: int, currency: string, formatted: string}
     */
    public function toArray(): array
    {
        return [
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency->code,
            'formatted' => $this->toDecimalString(),
        ];
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw new InvalidArgumentException("Cannot combine {$this->currency->code} with {$other->currency->code}; convert first.");
        }
    }
}
