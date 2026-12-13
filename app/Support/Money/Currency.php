<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * An ISO-4217 currency as the platform knows it: code, number of decimal
 * places (the "exponent") and symbol. The list lives in config/platform.php.
 */
final readonly class Currency
{
    private function __construct(
        public string $code,
        public int $exponent,
        public string $symbol,
        public string $name,
    ) {}

    /**
     * @throws InvalidArgumentException if the code is not a supported currency
     */
    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));

        /** @var array<string, array{exponent: int, symbol: string, name: string}> $all */
        $all = config('platform.currencies', []);

        if (! isset($all[$code])) {
            throw new InvalidArgumentException("Unsupported currency: {$code}.");
        }

        return new self($code, (int) $all[$code]['exponent'], (string) $all[$code]['symbol'], (string) $all[$code]['name']);
    }

    public static function default(): self
    {
        return self::of((string) config('platform.default_currency', 'USD'));
    }

    public static function isSupported(string $code): bool
    {
        return array_key_exists(strtoupper(trim($code)), (array) config('platform.currencies', []));
    }

    /**
     * @return list<string>
     */
    public static function supportedCodes(): array
    {
        return array_keys((array) config('platform.currencies', []));
    }

    /**
     * How many minor units make one major unit (100 for USD, 1 for a zero-decimal currency).
     *
     * @return numeric-string
     */
    public function minorPerMajor(): string
    {
        return bcpow('10', (string) $this->exponent, 0);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
