<?php

namespace App\Services\Imports;

use App\Exceptions\BusinessRuleException;
use DateTimeImmutable;

/**
 * Turns a mobile money statement (EcoCash, OneMoney, Telecash...) into the plain list of entries the import steps
 * already understand: Date, Type, Amount, Remarks, Category, Payment mode. Statements differ between wallets and
 * between years, so columns are recognised by their headings, in any order, with any lines above the headings.
 */
class MobileMoneyStatement
{
    public const HEADERS = ['Date', 'Type', 'Amount', 'Remarks', 'Category', 'Payment mode'];

    public const FEES = 'Mobile money charges';

    private const ROLES = [
        'date' => ['date', 'transaction date', 'date time', 'datetime', 'timestamp', 'txn date', 'completed at', 'trans date', 'time'],
        'ref' => ['transaction id', 'txn id', 'reference', 'ref', 'receipt no', 'receipt number', 'receipt', 'transaction reference', 'trans id', 'transaction no', 'id', 'reference number'],
        'desc' => ['description', 'details', 'narration', 'transaction details', 'remarks', 'particulars', 'comment', 'message', 'narrative'],
        'kind' => ['transaction type', 'type', 'txn type', 'trans type', 'transaction'],
        'amount' => ['amount', 'transaction amount', 'value', 'txn amount', 'trans amount'],
        'debit' => ['debit', 'debits', 'paid out', 'money out', 'withdrawn', 'amount out', 'dr', 'withdrawal', 'withdrawals'],
        'credit' => ['credit', 'credits', 'paid in', 'money in', 'deposited', 'amount in', 'cr', 'deposit', 'deposits'],
        'fee' => ['fee', 'fees', 'charge', 'charges', 'transaction fee', 'commission', 'txn fee', 'service fee'],
        'tax' => ['tax', 'levy', 'imt tax', 'excise duty', 'duty', 'transaction tax'],
        'balance' => ['balance', 'running balance', 'closing balance', 'wallet balance', 'new balance', 'balance after'],
        'currency' => ['currency', 'ccy', 'cur'],
        'status' => ['status', 'state', 'result'],
    ];

    private const DONE = ['', 'success', 'successful', 'completed', 'complete', 'ok', 'approved', 'processed', 'paid'];

    private const CURRENCY_ALIASES = ['ZIG' => 'ZWG', 'ZWG' => 'ZWG', 'US$' => 'USD', '$' => 'USD', 'USD' => 'USD', 'RTGS' => 'ZWL', 'ZWL' => 'ZWL', 'R' => 'ZAR'];

    /**
     * @param  list<list<string>>  $rows  every row of the first sheet, headings and anything above them included
     * @return array{rows: list<list<string>>, notes: list<string>}
     *
     * @throws BusinessRuleException
     */
    public function convert(array $rows, string $currency, string $wallet): array
    {
        [$at, $cols] = $this->headingRow($rows);
        $wallet = trim($wallet) === '' ? 'Mobile money' : mb_substr(trim($wallet), 0, 60);
        $dayFirst = $this->dayFirst(array_slice($rows, $at + 1), $cols['date']);

        $parsed = [];
        $left = ['lines' => 0, 'incomplete' => 0, 'currency' => []];

        foreach (array_slice($rows, $at + 1) as $row) {
            $day = $this->date((string) ($row[$cols['date']] ?? ''), $dayFirst);

            if ($day === null) {
                $left['lines']++; // totals, notes and page footers

                continue;
            }

            $status = mb_strtolower($this->at($row, $cols, 'status'));

            if (! in_array($status, self::DONE, true)) {
                $left['incomplete']++;

                continue;
            }

            $other = $this->otherCurrency($this->at($row, $cols, 'currency'), $currency);

            if ($other !== null) {
                $left['currency'][$other] = ($left['currency'][$other] ?? 0) + 1;

                continue;
            }

            $parsed[] = ['day' => $day, 'row' => $row, 'balance' => $this->number($this->at($row, $cols, 'balance'))];
        }

        if ($parsed === []) {
            throw new BusinessRuleException('import_empty', 'No transactions were found in this statement.');
        }

        $ascending = $parsed[0]['day'] <= $parsed[count($parsed) - 1]['day'];
        $out = [];
        $fees = 0;
        $unknown = 0;

        foreach ($parsed as $i => $p) {
            $row = $p['row'];
            $fee = $this->sum([$this->at($row, $cols, 'fee'), $this->at($row, $cols, 'tax')]);
            [$amount, $explicit] = $this->amountOf($row, $cols);

            if ($amount === null) {
                $left['lines']++;

                continue;
            }

            $neighbour = $parsed[$i + ($ascending ? -1 : 1)] ?? null;
            $type = $this->direction($row, $cols, $explicit, $amount, $fee, $p['balance'], $neighbour['balance'] ?? null);

            if ($type === '') {
                $unknown++;
            }

            $text = $this->remarks($row, $cols);
            $out[] = [$p['day'], $type, $this->plain($amount), $text, $this->category($row, $cols), $wallet];

            if ($fee > 0) {
                $fees++;
                $out[] = [$p['day'], 'out', $this->plain($fee), mb_substr('Charge for: '.$text, 0, 900), self::FEES, $wallet];
            }
        }

        if ($out === []) {
            throw new BusinessRuleException('import_empty', 'No transactions were found in this statement.');
        }

        $notes = ['Read '.(count($out) - $fees).' transactions from the statement'.($fees > 0 ? ", with {$fees} ".($fees === 1 ? 'charge' : 'charges').' added as separate cash out '.($fees === 1 ? 'entry' : 'entries') : '').'.'];

        foreach ($left['currency'] as $code => $n) {
            $notes[] = "{$n} ".($n === 1 ? 'row' : 'rows')." in {$code} left out, because this business keeps its books in {$currency}.";
        }

        $left['incomplete'] > 0 && $notes[] = "{$left['incomplete']} ".($left['incomplete'] === 1 ? 'transaction' : 'transactions').' that did not complete were left out.';
        $left['lines'] > 0 && $notes[] = $left['lines'] === 1 ? '1 other line (a total or a note) was ignored.' : "{$left['lines']} other lines (totals or notes) were ignored.";
        $unknown > 0 && $notes[] = "{$unknown} could not be told apart as money in or out. They will be listed as problems after the check.";

        return ['rows' => $out, 'notes' => $notes];
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array{0: int, 1: array<string, int>}
     */
    private function headingRow(array $rows): array
    {
        foreach (array_slice($rows, 0, 40, true) as $i => $row) {
            $cols = [];

            foreach ($row as $c => $name) {
                $key = trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $name)));

                foreach (self::ROLES as $role => $names) {
                    if (! isset($cols[$role]) && in_array($key, $names, true)) {
                        $cols[$role] = $c;

                        break;
                    }
                }
            }

            $money = isset($cols['amount']) || isset($cols['debit']) || isset($cols['credit']);

            if (isset($cols['date']) && $money) {
                return [(int) $i, $cols];
            }
        }

        throw new BusinessRuleException('statement_unrecognised', 'We could not find the date and amount columns in this statement. Choose "A spreadsheet or CSV file" instead and match the columns yourself.');
    }

    /** @param array<string, int> $cols */
    private function at(array $row, array $cols, string $role): string
    {
        return isset($cols[$role]) ? trim((string) ($row[$cols[$role]] ?? '')) : '';
    }

    /**
     * The amount of a row, and whether the file itself says if it is money in or out.
     *
     * @param  array<string, int>  $cols
     * @return array{0: string|null, 1: 'in'|'out'|null}
     */
    private function amountOf(array $row, array $cols): array
    {
        $debit = $this->number($this->at($row, $cols, 'debit'));
        $credit = $this->number($this->at($row, $cols, 'credit'));

        if ($debit !== null && $debit != 0 && ($credit === null || $credit == 0)) {
            return [$this->plain((string) abs($debit)), 'out'];
        }

        if ($credit !== null && $credit != 0 && ($debit === null || $debit == 0)) {
            return [$this->plain((string) abs($credit)), 'in'];
        }

        $raw = $this->at($row, $cols, 'amount');
        $value = $this->number($raw);

        if ($value === null || $value == 0) {
            return [null, null];
        }

        $sign = $value < 0 || preg_match('/^\s*\(.*\)\s*$/', $raw) ? 'out' : (str_starts_with(ltrim($raw), '+') ? 'in' : null);

        return [$this->plain((string) abs($value)), $sign];
    }

    /**
     * @param  array<string, int>  $cols
     * @param  'in'|'out'|null  $explicit
     */
    private function direction(array $row, array $cols, ?string $explicit, string $amount, float $fee, ?float $balance, ?float $before): string
    {
        if ($explicit !== null) {
            return $explicit;
        }

        // The running balance does not lie: it went up for money in and down for money out.
        if ($balance !== null && $before !== null) {
            $change = round($balance - $before, 2);
            $value = (float) $amount;

            if (abs($change - $value) < 0.005) {
                return 'in';
            }

            if (abs($change + $value) < 0.005 || abs($change + $value + $fee) < 0.005) {
                return 'out';
            }
        }

        $words = mb_strtolower($this->at($row, $cols, 'kind').' '.$this->at($row, $cols, 'desc'));
        $in = (bool) preg_match('/\b(received|receive|deposit|cash ?in|credit|top ?up|refund|reversal|salary|collection|collected|from)\b/', $words);
        $out = (bool) preg_match('/\b(sent|send|paid|pay|payment|withdraw|withdrawal|cash ?out|airtime|bundle|bundles|bill|purchase|buy|bought|debit|merchant|transfer to|to)\b/', $words);

        return $in === $out ? '' : ($in ? 'in' : 'out');
    }

    /** @param array<string, int> $cols */
    private function remarks(array $row, array $cols): string
    {
        $kind = $this->at($row, $cols, 'kind');
        $desc = $this->at($row, $cols, 'desc');
        $text = $kind !== '' && $desc !== '' && mb_stripos($desc, $kind) === false ? "{$kind}: {$desc}" : ($desc !== '' ? $desc : $kind);
        $ref = $this->at($row, $cols, 'ref');
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return mb_substr($ref !== '' ? trim($text.' (Ref '.$ref.')') : $text, 0, 900);
    }

    /** @param array<string, int> $cols */
    private function category(array $row, array $cols): string
    {
        return preg_match('/\bairtime\b/i', $this->at($row, $cols, 'kind').' '.$this->at($row, $cols, 'desc')) ? 'Airtime' : '';
    }

    /** @param list<list<string>> $rows */
    private function dayFirst(array $rows, int $column): bool
    {
        $monthFirst = false;

        foreach ($rows as $row) {
            if (preg_match('/^\s*(\d{1,2})[\/.\-](\d{1,2})[\/.\-]\d{2,4}/', (string) ($row[$column] ?? ''), $m)) {
                if ((int) $m[1] > 12) {
                    return true;
                }

                $monthFirst = $monthFirst || (int) $m[2] > 12;
            }
        }

        return ! $monthFirst;
    }

    private function date(string $value, bool $dayFirst): ?string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})/', $value, $m)) {
            [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $y < 100 && $y += 2000;
            [$d, $mo] = $dayFirst ? [$a, $b] : [$b, $a];
        } elseif (preg_match('/[a-z]{3}/i', $value) && preg_match('/\d{4}|\d{2}\b/', $value)) {
            $parsed = date_create_immutable(trim((string) preg_replace('/\s+\d{1,2}:\d{2}.*$/', '', $value)));

            return $parsed instanceof DateTimeImmutable && $this->sane((int) $parsed->format('Y')) ? $parsed->format('Y-m-d') : null;
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) && $this->sane($y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    private function sane(int $year): bool
    {
        return $year >= 2000 && $year <= (int) date('Y') + 1;
    }

    private function otherCurrency(string $value, string $own): ?string
    {
        $code = strtoupper(trim($value));

        if ($code === '') {
            return null;
        }

        $code = self::CURRENCY_ALIASES[$code] ?? $code;
        $mine = self::CURRENCY_ALIASES[strtoupper($own)] ?? strtoupper($own);

        return $code === $mine ? null : $code;
    }

    /** "USD 1,234.50", "$12", "(15.00)", "-3,5" -> a number; null when there is none. */
    private function number(string $value): ?float
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('/\d/', $value)) {
            return null;
        }

        $negative = str_contains($value, '-') || (str_starts_with($value, '(') && str_ends_with($value, ')'));
        $digits = (string) preg_replace('/[^0-9.,]/', '', $value);

        if (preg_match('/^\d+(\.\d{3})*,\d{1,2}$/', $digits)) {
            $digits = str_replace(['.', ','], ['', '.'], $digits); // 1.234,50
        } else {
            $digits = str_replace(',', '', $digits);
        }

        return is_numeric($digits) ? ($negative ? -1 : 1) * (float) $digits : null;
    }

    /** @param list<string> $values */
    private function sum(array $values): float
    {
        return round(array_sum(array_map(fn (string $v): float => abs($this->number($v) ?? 0.0), $values)), 4);
    }

    private function plain(string|float $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
    }
}
