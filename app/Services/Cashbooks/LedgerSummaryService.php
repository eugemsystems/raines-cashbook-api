<?php

namespace App\Services\Cashbooks;

use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Totals straight from the ledger (never the cached columns). Shared by the entry header tiles, dashboards, reports,
 * the evening summary and the Coach.
 *
 * Amounts in different currencies are never added together: sumByCurrency() gives one line per currency, in each
 * entry's own currency. This is the one place a later "show in base currency" option should be added.
 */
class LedgerSummaryService
{
    public function __construct(private readonly EntryQuery $entries) {}

    /**
     * @return array{cash_in: int, cash_out: int, net: int, count: int, currency: string, by_currency: list<array{currency: string, cash_in: int, cash_out: int, net: int, count: int}>}
     */
    public function forBook(Business $business, Book $book, EntryFilter $filter): array
    {
        // Transfers move money between your own accounts: never income or expense.
        $query = $this->entries->for($business, $book, $filter)->where('entries.is_transfer', false);

        return $this->totals($query, $business, $book->currencyCode($business));
    }

    /**
     * Totals per currency, plus the main currency's line at the top level so single-currency screens read as before.
     * `$main` is the currency the top level shows (the cashbook's, or the business's main currency); its line is
     * first in `by_currency` even when it has no entries.
     *
     * @param  Builder<Entry>  $query
     * @return array{cash_in: int, cash_out: int, net: int, count: int, currency: string, by_currency: list<array{currency: string, cash_in: int, cash_out: int, net: int, count: int}>}
     */
    public function totals(Builder $query, Business $business, ?string $main = null): array
    {
        $main ??= $business->currency;
        $lines = self::sumByCurrency($query, $main);
        $top = $lines[0];

        return ['cash_in' => $top['cash_in'], 'cash_out' => $top['cash_out'], 'net' => $top['net'], 'count' => array_sum(array_column($lines, 'count')), 'currency' => $main, 'by_currency' => $lines];
    }

    /**
     * Cash in, cash out and net for each currency the entries are in, in that currency. `$first` (when given) leads
     * the list and is present even with no entries; the rest follow alphabetically.
     *
     * @param  Builder<Entry>  $query
     * @return list<array{currency: string, cash_in: int, cash_out: int, net: int, count: int}>
     */
    public static function sumByCurrency(Builder $query, ?string $first = null): array
    {
        $rows = (clone $query)->toBase()->reorder()->groupBy('entries.currency')->selectRaw(
            'entries.currency as currency,'
            .' coalesce(sum(case when entries.type = 1 then entries.amount_minor else 0 end), 0) as cash_in,'
            .' coalesce(sum(case when entries.type = 2 then entries.amount_minor else 0 end), 0) as cash_out,'
            .' count(*) as entries_count'
        )->get();

        $lines = [];

        foreach ($rows as $row) {
            $in = (int) $row->cash_in;
            $out = (int) $row->cash_out;
            $lines[(string) $row->currency] = ['currency' => (string) $row->currency, 'cash_in' => $in, 'cash_out' => $out, 'net' => $in - $out, 'count' => (int) $row->entries_count];
        }

        ksort($lines);

        if ($first !== null) {
            $lead = $lines[$first] ?? ['currency' => $first, 'cash_in' => 0, 'cash_out' => 0, 'net' => 0, 'count' => 0];
            unset($lines[$first]);
            $lines = [$first => $lead] + $lines;
        }

        return array_values($lines);
    }
}
