<?php

namespace App\Services\Imports;

use App\Support\Money\AmountParser;
use App\Support\Money\InvalidAmountException;
use DateTimeImmutable;

/** Turns one CSV row into either clean entry/contact data or a list of what is wrong with it. */
class ImportRowMapper
{
    /**
     * What "Detect automatically" tries, in this order. A day before a month is preferred to the American order,
     * and a two-digit year (1-Dec-26, 01/12/26) means 20xx.
     */
    public const DATE_FORMATS = [
        'Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y',
        'j-M-Y', 'j-M-y', 'j M Y', 'j M y', 'j/M/Y', 'j/M/y', 'j.M.Y', 'j F Y', 'j-F-Y', // 1-Dec-26, 1 Dec 2026, 1 December 2026
        'M j, Y', 'M j Y', 'F j, Y', 'M-j-Y', // Dec 1, 2026
        'd/m/y', 'd-m-y', 'd.m.y', 'm/d/y', // 01/12/26
        'Y.m.d', 'Ymd',
    ];

    private const IN_WORDS = ['in', 'cash in', 'cashin', 'income', 'credit', 'cr', 'receipt', 'received', '+'];

    private const OUT_WORDS = ['out', 'cash out', 'cashout', 'expense', 'debit', 'dr', 'payment', 'paid', '-'];

    public function __construct(private readonly AmountParser $parser) {}

    /**
     * @param  list<string>  $row
     * @param  array<string, int|null>  $cols  field => column index
     * @param  array<string, mixed>  $options
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function entry(array $row, array $cols, array $options): array
    {
        $errors = [];
        $get = fn (string $f): string => isset($cols[$f]) ? trim($row[$cols[$f]] ?? '') : '';

        $date = $this->date($get('date'), (string) ($options['date_format'] ?? 'Y-m-d'));

        if ($date === null) {
            $errors[] = $get('date') === '' ? 'Date is missing.' : "Date \"{$get('date')}\" does not match the chosen format.";
        }

        [$type, $amount] = $this->typeAndAmount($get, $cols, $options, $errors);

        $minor = null;

        if ($amount !== null) {
            try {
                $minor = $this->parser->parse($amount);
            } catch (InvalidAmountException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $remarks = $get('remarks');

        if (mb_strlen($remarks) > 1000) {
            $errors[] = 'Remarks are longer than 1000 characters.';
        }

        foreach (['contact' => 255, 'category' => 255, 'payment_mode' => 255] as $f => $max) {
            if (mb_strlen($get($f)) > $max) {
                $errors[] = ucfirst(str_replace('_', ' ', $f)).' is too long.';
            }
        }

        return ['errors' => $errors, 'data' => [
            'type' => $type, 'amount' => $amount, 'amount_minor' => $minor, 'date' => $date,
            'remarks' => $remarks === '' ? null : $remarks,
            'contact' => $get('contact') ?: null, 'category' => $get('category') ?: null, 'payment_mode' => $get('payment_mode') ?: null,
        ]];
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int|null>  $cols
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function contact(array $row, array $cols): array
    {
        $get = fn (string $f): string => isset($cols[$f]) ? trim($row[$cols[$f]] ?? '') : '';
        $errors = [];
        $name = $get('name');
        $phone = preg_replace('/[\s\-().]/', '', $get('phone')) ?? '';
        $type = strtolower($get('type'));

        if ($name === '') {
            $errors[] = 'Name is missing.';
        } elseif (mb_strlen($name) > 255) {
            $errors[] = 'Name is too long.';
        }

        if ($phone !== '' && ! preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            $errors[] = 'Phone must be in international format, e.g. +263771234567.';
        }

        if ($type !== '' && ! in_array($type, ['customer', 'supplier'], true)) {
            $errors[] = 'Type must be customer or supplier.';
        }

        return ['errors' => $errors, 'data' => ['name' => $name, 'phone' => $phone === '' ? null : $phone, 'type' => $type === '' ? 'customer' : $type]];
    }

    /**
     * @param  callable(string): string  $get
     * @param  array<string, int|null>  $cols
     * @param  array<string, mixed>  $options
     * @param  list<string>  $errors
     * @return array{0: string|null, 1: string|null}
     */
    private function typeAndAmount(callable $get, array $cols, array $options, array &$errors): array
    {
        if (isset($cols['amount_in']) || isset($cols['amount_out'])) {
            $in = $this->numeric($get('amount_in'));
            $out = $this->numeric($get('amount_out'));

            if ($in !== null && $out !== null) {
                $errors[] = 'Both the cash in and cash out columns have an amount.';

                return [null, null];
            }

            if ($in === null && $out === null) {
                $errors[] = 'No amount in the cash in or cash out column.';

                return [null, null];
            }

            return $in !== null ? ['in', $in] : ['out', (string) $out];
        }

        $raw = $get('amount');

        if ($raw === '') {
            $errors[] = 'Amount is missing.';

            return [null, null];
        }

        $negative = str_starts_with($raw, '-') || (str_starts_with($raw, '(') && str_ends_with($raw, ')'));
        $amount = ltrim(trim($raw, '()'), '-+');

        $type = null;

        if (isset($cols['type'])) {
            $word = mb_strtolower($get('type'));
            $in = array_map('mb_strtolower', (array) ($options['in_values'] ?? self::IN_WORDS));
            $out = array_map('mb_strtolower', (array) ($options['out_values'] ?? self::OUT_WORDS));
            $type = in_array($word, $in, true) ? 'in' : (in_array($word, $out, true) ? 'out' : null);

            if ($type === null) {
                $errors[] = $word === '' ? 'Type is missing.' : "Type \"{$get('type')}\" is not recognised as cash in or cash out.";
            }
        } elseif (in_array($options['default_type'] ?? null, ['in', 'out'], true) && ! $negative) {
            $type = (string) $options['default_type'];
        } else {
            $type = $negative ? 'out' : 'in';
        }

        return [$type, $amount];
    }

    /** A non-empty, non-zero cell becomes its amount text; blank and zero count as "nothing here". */
    private function numeric(string $value): ?string
    {
        $clean = ltrim(trim($value), '-+');

        if ($clean === '' || preg_match('/^[0.,\s]+$/', $clean)) {
            return null;
        }

        return $clean;
    }

    private function date(string $value, string $format): ?string
    {
        if ($value === '') {
            return null;
        }

        $value = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', '', $value) ?? $value;
        $formats = $format === 'auto' ? self::DATE_FORMATS : [$format];

        foreach ($formats as $f) {
            $d = DateTimeImmutable::createFromFormat('!'.$f, $value);
            $errors = DateTimeImmutable::getLastErrors();

            if ($d !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $year = (int) $d->format('Y');

                // A reading that gives an impossible year (01/12/26 read as the year 26) is not the right format: try the next.
                if ($year >= 1970 && $year <= (int) date('Y') + 1) {
                    return $d->format('Y-m-d');
                }
            }
        }

        return null;
    }
}
