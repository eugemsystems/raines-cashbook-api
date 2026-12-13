<?php

namespace App\Services\Paste;

/**
 * Reads a pasted day sheet ("4102   $23", "EXPENSES", "Lunch.  $81", "Total Expenses  $12416") into rows.
 * Plain rules, no AI: free, instant and private. Total lines are never rows; they are used to check the rows.
 */
class PastedTextParser
{
    public const BROUGHT_FORWARD = 'Balance Brought Forward';

    public const COLLECTION = 'Cash Collection';

    private const LINE = '/^(?<label>.*?)(?:\s|\.|:|=|-)*(?<cur>US\$|\$|USD\s?|ZAR\s?|ZWG\s?|ZiG\s?)\s*(?<amount>\d[\d,]*(?:\.\d{1,2})?)\s*$/iu';

    private const BARE = '/^(?<label>.*?\S)(?:\s{2,}|\t|\s*[:=]\s*)(?<amount>\d[\d,]*(?:\.\d{1,2})?)\s*$/u';

    /** First match wins. */
    private const OUT_CATEGORIES = [
        '/collect|banked|deposit/i' => self::COLLECTION,
        '/lunch|food|meal|breakfast|supper/i' => 'Meals',
        '/airtime|data bundle|internet|wifi/i' => 'Airtime & Data',
        '/licen[cs]e/i' => 'Licences',
        '/purchase|stock|supplier/i' => 'Purchases',
        '/parking|transport|fuel|diesel|petrol|taxi|deliver|logistic/i' => 'Transport',
        '/salar|wage/i' => 'Salaries',
        '/rent\b/i' => 'Rent',
        '/electric|zesa|water bill/i' => 'Utilities',
    ];

    /**
     * @return array{rows: list<array{type: string, amount: string, remarks: string, category: string, brought_forward: bool}>, totals: list<array{label: string, scope: string, stated: string}>, warnings: list<string>}
     */
    public function parse(string $text): array
    {
        $rows = $totals = $warnings = [];
        $type = 'in';

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            $line = trim(str_replace("\u{00A0}", ' ', $raw));

            if ($line === '') {
                continue;
            }

            if (! preg_match(self::LINE, $line, $m) && ! preg_match(self::BARE, $line, $m)) {
                if (preg_match('/^\W*(expenses?|expenditure|cash\s*out|payments?)\W*$/i', $line)) {
                    $type = 'out';
                } elseif (preg_match('/^\W*(income|sales|revenue|receipts?|cash\s*in)\W*$/i', $line)) {
                    $type = 'in';
                } elseif (preg_match('/\d/', $line)) {
                    $warnings[] = "Not read: \"{$line}\"";
                }

                continue;
            }

            $label = trim((string) preg_replace('/\s+/', ' ', $m['label']), " \t.:=-*");
            $amount = str_replace(',', '', $m['amount']);

            if (preg_match('/\btotal\b/i', $label)) {
                $scope = preg_match('/expense|cash\s*out|paid/i', $label) ? 'out' : (preg_match('/grand/i', $label) ? 'all_in' : ($type === 'out' ? 'out' : 'sales'));
                $totals[] = ['label' => $label, 'scope' => $scope, 'stated' => $amount];

                continue;
            }

            if ((float) $amount <= 0) {
                continue;
            }

            $forward = $type === 'in' && preg_match('/\bbalance\b|b\/f|brought\s*forward|opening/i', $label) === 1;
            $isRef = preg_match('/^\d{3,}$/', $label) === 1;
            $remarks = $label === '' ? '' : ($isRef ? "Ref {$label}" : $label);

            $rows[] = [
                'type' => $type,
                'amount' => $amount,
                'remarks' => $remarks,
                'category' => $forward ? self::BROUGHT_FORWARD : $this->category($type, $label),
                'brought_forward' => $forward,
            ];
        }

        return ['rows' => $rows, 'totals' => $totals, 'warnings' => $warnings];
    }

    /**
     * Compares the rows with the totals written in the text.
     *
     * @param  list<array{type: string, amount: string, brought_forward: bool}>  $rows
     * @param  list<array{label: string, scope: string, stated: string}>  $totals
     * @return list<array{label: string, stated: string, found: string, ok: bool}>
     */
    public function check(array $rows, array $totals): array
    {
        return array_map(function (array $t) use ($rows): array {
            $found = '0';

            foreach ($rows as $row) {
                $counts = match ($t['scope']) {
                    'out' => $row['type'] === 'out',
                    'all_in' => $row['type'] === 'in',
                    default => $row['type'] === 'in' && ! $row['brought_forward'],
                };
                $counts && $found = bcadd($found, $row['amount'], 2);
            }

            return ['label' => $t['label'], 'stated' => bcadd($t['stated'], '0', 2), 'found' => bcadd($found, '0', 2), 'ok' => bccomp($found, $t['stated'], 2) === 0];
        }, $totals);
    }

    private function category(string $type, string $label): string
    {
        if ($type === 'in') {
            return 'Sales';
        }

        foreach (self::OUT_CATEGORIES as $pattern => $name) {
            if (preg_match($pattern, $label)) {
                return $name;
            }
        }

        return 'Other Expenses';
    }
}
