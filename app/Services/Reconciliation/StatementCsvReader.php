<?php

namespace App\Services\Reconciliation;

use App\Exceptions\BusinessRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** Reads a bank-statement CSV into the line shape ReconciliationService::createStatement() takes. */
class StatementCsvReader
{
    private const GUESS = [
        'date' => ['date', 'posted', 'posting date', 'transaction date', 'value date'],
        'description' => ['description', 'details', 'narrative', 'narration', 'memo', 'particulars'],
        'reference' => ['reference', 'ref', 'reference number', 'cheque'],
        'amount' => ['amount', 'value'],
        'debit' => ['debit', 'withdrawal', 'withdrawals', 'money out', 'paid out'],
        'credit' => ['credit', 'deposit', 'deposits', 'money in', 'paid in'],
        'balance' => ['balance', 'running balance'],
    ];

    /**
     * @param  array<string, string>  $mapping  field => CSV header (any missing field is guessed from the headers)
     * @return array{headers: list<string>, lines: list<array<string, string|null>>}
     *
     * @throws BusinessRuleException
     */
    public function read(UploadedFile $file, array $mapping = [], string $dateFormat = 'auto', int $max = 5000): array
    {
        $h = fopen((string) $file->getRealPath(), 'rb') ?: throw new BusinessRuleException('statement_unreadable', 'The file could not be read.');
        $headers = null;
        $cols = [];
        $lines = [];
        $rawDates = [];

        try {
            while (($row = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
                $row = array_map(fn ($v): string => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $v) ?? ''), $row);

                if (implode('', $row) === '') {
                    continue;
                }

                if ($headers === null) {
                    $headers = $row;
                    $cols = $this->columns($headers, $mapping);

                    if (! isset($cols['date']) || (! isset($cols['amount']) && ! isset($cols['debit']) && ! isset($cols['credit']))) {
                        throw new BusinessRuleException('statement_columns', 'Could not find the date and amount columns. Send a mapping for them.');
                    }

                    continue;
                }

                if (count($lines) >= $max) {
                    throw new BusinessRuleException('statement_too_large', "A statement can have at most {$max} lines.");
                }

                // Statements printed page by page repeat the headings on each page.
                if (array_map('mb_strtolower', $row) === array_map('mb_strtolower', $headers)) {
                    continue;
                }

                $get = fn (string $f): string => isset($cols[$f]) ? ($row[$cols[$f]] ?? '') : '';
                $amount = $this->number($get('amount'));

                if ($amount === '') {
                    $credit = $this->number($get('credit'));
                    $debit = $this->number($get('debit'));
                    // A debit is money out; a negative debit is a reversal, so money back in.
                    $amount = $credit !== '' && (float) $credit !== 0.0 ? $credit : ($debit !== '' ? $this->negate($debit) : '');
                }

                // Lines without any amount are not transactions: page totals, "Opening Balance", or the account
                // number and holder's name between pages. Every line with an amount is still checked in full.
                if ($amount === '') {
                    continue;
                }

                $rawDates[] = $get('date');
                $lines[] = ['date' => '', 'description' => $get('description'), 'reference' => $get('reference') ?: null, 'amount' => $amount, 'balance' => $this->number($get('balance')) ?: null];
            }
        } finally {
            fclose($h);
        }

        if ($headers !== null && $lines === []) {
            throw new BusinessRuleException('statement_empty', 'No transactions were found in the file. Check that it has amounts in the debit, credit or amount column.');
        }

        // The date format is worked out from the whole column, so 03/04/2026 is read the same way on every line.
        $dates = $this->dates($rawDates, $dateFormat);

        foreach ($lines as $i => $line) {
            $lines[$i]['date'] = $dates[$i];
        }

        return ['headers' => $headers ?? [], 'lines' => $lines];
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, string>  $mapping
     * @return array<string, int>
     */
    private function columns(array $headers, array $mapping): array
    {
        $lower = array_map('mb_strtolower', $headers);
        $cols = [];

        foreach (self::GUESS as $field => $names) {
            if (isset($mapping[$field])) {
                $i = array_search(mb_strtolower($mapping[$field]), $lower, true);
                $i === false || $cols[$field] = (int) $i;

                continue;
            }

            foreach ($names as $n) {
                $i = array_search($n, $lower, true);

                if ($i !== false) {
                    $cols[$field] = (int) $i;

                    break;
                }
            }
        }

        return $cols;
    }

    private function negate(string $n): string
    {
        return str_starts_with($n, '-') ? substr($n, 1) : '-'.$n;
    }

    private function number(string $v): string
    {
        $v = trim($v);

        if ($v === '') {
            return '';
        }

        $neg = (str_starts_with($v, '(') && str_ends_with($v, ')')) || str_starts_with($v, '-') || str_ends_with($v, '-');
        $digits = preg_replace('/[^0-9.]/', '', str_replace(',', '', $v)) ?? '';

        return $digits === '' ? '' : ($neg ? '-' : '').$digits;
    }

    /**
     * Reads every date in the column. With 'auto', the first way of writing dates that fits every line wins (so a
     * column is never read half day-first, half month-first); a column that mixes styles falls back to line by line.
     *
     * @param  list<string>  $values
     * @return list<string> Y-m-d, one per value
     *
     * @throws BusinessRuleException
     */
    private function dates(array $values, string $format): array
    {
        $texts = array_map(fn (string $v): string => $this->clean($v), $values);
        $families = $format === 'auto' ? self::families() : [[trim((string) preg_replace('/\s+/', ' ', str_replace(',', ' ', $format)))]];

        foreach ($families as $family) {
            $out = [];

            foreach ($texts as $t) {
                $d = $this->parse($family, $t);

                if ($d === null) {
                    continue 2;
                }

                $out[] = $d;
            }

            return $out;
        }

        // No single style fits the whole column: read each line on its own, in the same order of preference.
        return array_map(function (string $t, string $raw) use ($families): string {
            foreach ($families as $family) {
                $d = $this->parse($family, $t);

                if ($d !== null) {
                    return $d;
                }
            }

            throw new BusinessRuleException('statement_date', "Could not read the date \"{$raw}\" in the statement. Check the date column, or tell us the date format (for example d/m/Y).");
        }, $texts, $values);
    }

    /** Drops a time, a leading weekday and commas, so "Tue, 12 Aug 2026 14:22" and "Aug 12, 2026" can be matched. */
    private function clean(string $v): string
    {
        $text = trim((string) preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?\s*(AM|PM|am|pm)?\s*(Z|[+-]\d{2}:?\d{2})?$/', '', trim($v)));
        $text = (string) preg_replace('/^(mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?,?\s+/i', '', $text);
        $text = (string) preg_replace('/\bsept\b/i', 'Sep', $text);

        return trim((string) preg_replace('/\s+/', ' ', str_replace(',', ' ', $text)));
    }

    /** @param  list<string>  $family  padding variants of one way of writing a date */
    private function parse(array $family, string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        foreach ($family as $f) {
            try {
                $d = CarbonImmutable::createFromFormat('!'.$f, $text);
            } catch (\Throwable) {
                continue; // this variant does not fit: try the next one
            }

            if ($d instanceof CarbonImmutable && $d->year >= 1900 && mb_strtolower($d->format($f)) === mb_strtolower($text)) {
                return $d->toDateString();
            }
        }

        return null;
    }

    /**
     * Ways of writing a date, most likely first: year first, then day first (as banks in the region do), then month
     * name first, and month-first numbers last, only when the day-first reading cannot fit the column.
     *
     * @return list<list<string>>
     */
    private static function families(): array
    {
        $f = [];

        foreach (['-', '/', '.', ' '] as $s) {
            $f[] = ["Y{$s}m{$s}d", "Y{$s}n{$s}j", "Y{$s}m{$s}j", "Y{$s}n{$s}d"];
        }

        $f[] = ['Ymd'];

        foreach (['/', '-', '.', ' '] as $s) {
            foreach (['Y', 'y'] as $y) {
                $f[] = ["d{$s}m{$s}{$y}", "j{$s}n{$s}{$y}", "d{$s}n{$s}{$y}", "j{$s}m{$s}{$y}"];
                $f[] = ["d{$s}M{$s}{$y}", "j{$s}M{$s}{$y}", "d{$s}F{$s}{$y}", "j{$s}F{$s}{$y}"];
            }
        }

        foreach ([' ', '-', '/'] as $s) {
            foreach (['Y', 'y'] as $y) {
                $f[] = ["M{$s}d{$s}{$y}", "M{$s}j{$s}{$y}", "F{$s}d{$s}{$y}", "F{$s}j{$s}{$y}"];
            }
        }

        foreach (['/', '-', '.'] as $s) {
            foreach (['Y', 'y'] as $y) {
                $f[] = ["m{$s}d{$s}{$y}", "n{$s}j{$s}{$y}", "m{$s}j{$s}{$y}", "n{$s}d{$s}{$y}"];
            }
        }

        return $f;
    }
}
