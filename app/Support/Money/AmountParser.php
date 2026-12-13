<?php

namespace App\Support\Money;

/**
 * Turns what a person types into an amount — "890", "12.50", "1,000" or an
 * expression like "100+200*3" or "(50+25)/2" — into integer minor units.
 *
 * Safe by construction: a hand-written recursive-descent parser over BCMath.
 * There is NO eval and nothing but digits, `. + - * / x × ( )`, spaces and
 * thousands commas ever reaches it. The server is authoritative; a client may
 * preview the result but must send the raw text.
 *
 * Rounding: half-up to the currency's decimal places, applied once at the end
 * (intermediate maths runs at 12 decimal places). Division by zero, an empty
 * input, an unbalanced bracket, too long an input, too deep a nesting, or a
 * result above config('platform.max_amount_minor') are all refused with an
 * InvalidAmountException whose message is fit to show to a user.
 */
final class AmountParser
{
    private const MAX_LENGTH = 120;

    private const MAX_DEPTH = 32;

    private const MAX_NUMBER_DIGITS = 18;

    private const SCALE = 12;

    /** @var list<array{string, string}> */
    private array $tokens = [];

    private int $position = 0;

    private int $depth = 0;

    /**
     * @param  bool  $allowNonPositive  true only for balances; entry amounts must be greater than zero
     *
     * @throws InvalidAmountException
     */
    public function parse(string $input, ?Currency $currency = null, bool $allowNonPositive = false): int
    {
        $currency ??= Currency::default();
        $this->tokens = $this->tokenize($this->normalise($input));
        $this->position = 0;
        $this->depth = 0;

        if ($this->tokens === []) {
            throw new InvalidAmountException('Enter an amount.');
        }

        $value = $this->expression();

        if (! $this->atEnd()) {
            throw new InvalidAmountException('That amount is not valid.');
        }

        $minor = $this->toMinorUnits($value, $currency);

        if (! $allowNonPositive && bccomp($minor, '0', 0) <= 0) {
            throw new InvalidAmountException('The amount must be greater than zero.');
        }

        $max = (string) config('platform.max_amount_minor', 10_000_000_000_000);

        if (! is_numeric($max)) {
            $max = '10000000000000';
        }

        if (bccomp(bcmul($minor, bccomp($minor, '0', 0) < 0 ? '-1' : '1', 0), $max, 0) > 0) {
            throw new InvalidAmountException('That amount is too large.');
        }

        return (int) $minor;
    }

    /** Like parse(), but returns null instead of throwing — for "is this valid?" checks. */
    public function tryParse(string $input, ?Currency $currency = null): ?int
    {
        try {
            return $this->parse($input, $currency);
        } catch (InvalidAmountException) {
            return null;
        }
    }

    private function normalise(string $input): string
    {
        if (mb_strlen($input) > self::MAX_LENGTH) {
            throw new InvalidAmountException('That amount is too long.');
        }

        $input = str_replace(['×', '÷', "\u{00A0}"], ['*', '/', ' '], $input);
        // "x" as a multiplication sign only between digits/brackets, never as a letter we'd otherwise reject.
        $input = (string) preg_replace('/(?<=[\d\)])\s*[xX]\s*(?=[\d\(\.])/', '*', $input);
        $input = trim($input);

        // Thousands separators: only a well-formed group like 1,000 or 12,345,678.50 — never a stray comma.
        $input = (string) preg_replace_callback(
            '/\d{1,3}(?:,\d{3})+(?!\d)/',
            static fn (array $m): string => str_replace(',', '', $m[0]),
            $input,
        );

        if (str_contains($input, ',')) {
            throw new InvalidAmountException('That amount is not valid.');
        }

        return $input;
    }

    /**
     * @return list<array{string, string}> [type, text] with type one of num, op, lp, rp
     */
    private function tokenize(string $input): array
    {
        $tokens = [];
        $length = strlen($input);
        $i = 0;

        while ($i < $length) {
            $char = $input[$i];

            if ($char === ' ' || $char === "\t") {
                $i++;

                continue;
            }

            if (ctype_digit($char) || $char === '.') {
                if (! preg_match('/\G(?:\d+(?:\.\d*)?|\.\d+)/', $input, $m, 0, $i)) {
                    throw new InvalidAmountException('That amount is not valid.');
                }

                $number = $m[0];

                if (strlen(str_replace('.', '', $number)) > self::MAX_NUMBER_DIGITS) {
                    throw new InvalidAmountException('That amount is too large.');
                }

                $tokens[] = ['num', rtrim($number, '.') === '' ? '0' : rtrim($number, '.')];
                $i += strlen($number);

                continue;
            }

            if (str_contains('+-*/', $char)) {
                $tokens[] = ['op', $char];
            } elseif ($char === '(') {
                $tokens[] = ['lp', $char];
            } elseif ($char === ')') {
                $tokens[] = ['rp', $char];
            } else {
                throw new InvalidAmountException('Only numbers and + - * / ( ) can be used in an amount.');
            }

            $i++;
        }

        return $tokens;
    }

    /**
     * expression := term (('+'|'-') term)*
     *
     * @return numeric-string
     */
    private function expression(): string
    {
        $value = $this->term();

        while ($this->peekOp('+', '-')) {
            $operator = $this->tokens[$this->position++][1];
            $right = $this->term();
            $value = $operator === '+' ? bcadd($value, $right, self::SCALE) : bcsub($value, $right, self::SCALE);
            $this->guardMagnitude($value);
        }

        return $value;
    }

    /**
     * term := factor (('*'|'/') factor)*
     *
     * @return numeric-string
     */
    private function term(): string
    {
        $value = $this->factor();

        while ($this->peekOp('*', '/')) {
            $operator = $this->tokens[$this->position++][1];
            $right = $this->factor();

            if ($operator === '/') {
                if (bccomp($right, '0', self::SCALE) === 0) {
                    throw new InvalidAmountException('You cannot divide by zero.');
                }

                $value = bcdiv($value, $right, self::SCALE);
            } else {
                $value = bcmul($value, $right, self::SCALE);
            }

            $this->guardMagnitude($value);
        }

        return $value;
    }

    /**
     * factor := ('+'|'-') factor | number | '(' expression ')'
     *
     * @return numeric-string
     */
    private function factor(): string
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new InvalidAmountException('That amount is too complicated.');
        }

        $token = $this->tokens[$this->position] ?? null;

        if ($token === null) {
            throw new InvalidAmountException('That amount is not valid.');
        }

        if ($token[0] === 'op' && ($token[1] === '+' || $token[1] === '-')) {
            $this->position++;
            $value = $this->factor();
            $result = $token[1] === '-' ? bcmul($value, '-1', self::SCALE) : $value;
        } elseif ($token[0] === 'num' && is_numeric($token[1])) {
            $this->position++;
            $result = bcadd($token[1], '0', self::SCALE);
        } elseif ($token[0] === 'lp') {
            $this->position++;
            $result = $this->expression();
            $closing = $this->tokens[$this->position] ?? null;

            if ($closing === null || $closing[0] !== 'rp') {
                throw new InvalidAmountException('A bracket in that amount is not closed.');
            }

            $this->position++;
        } else {
            throw new InvalidAmountException('That amount is not valid.');
        }

        $this->depth--;

        return $result;
    }

    private function atEnd(): bool
    {
        return $this->position >= count($this->tokens);
    }

    private function peekOp(string ...$operators): bool
    {
        $token = $this->tokens[$this->position] ?? null;

        return $token !== null && $token[0] === 'op' && in_array($token[1], $operators, true);
    }

    /** Stops a runaway expression (e.g. 99999999*99999999*…) before the numbers get absurd. */
    private function guardMagnitude(string $value): void
    {
        if (strlen(ltrim($value, '-')) > 40) {
            throw new InvalidAmountException('That amount is too large.');
        }
    }

    /**
     * Half-up rounding to the currency's exponent, returned as a whole-number string of minor units.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private function toMinorUnits(string $value, Currency $currency): string
    {
        $scaled = bcmul($value, $currency->minorPerMajor(), self::SCALE);
        $negative = bccomp($scaled, '0', self::SCALE) < 0;
        $absolute = $negative ? bcmul($scaled, '-1', self::SCALE) : $scaled;
        $rounded = bcadd(bcadd($absolute, '0.5', self::SCALE), '0', 0); // +0.5 then truncate = half-up

        return $negative ? bcmul($rounded, '-1', 0) : $rounded;
    }
}
