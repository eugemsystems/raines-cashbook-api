<?php

namespace App\Services\Reports;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Cashbooks\EntryQuery;
use App\Services\Cashbooks\LedgerSummaryService;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Turns the shared entry filter into a report. The totals come from LedgerSummaryService (the same code as the
 * book summary), so a report and the screen can never disagree. Transfers between your own accounts are never
 * income or expense and are left out of every total and grouped figure.
 */
class ReportBuilder
{
    private const TITLES = [
        'all_entries' => 'All entries', 'day_wise' => 'Day-wise summary', 'contact_wise' => 'Contact-wise summary',
        'category_wise' => 'Category-wise summary', 'payment_mode_wise' => 'Payment-mode-wise summary',
    ];

    /** The currency of the report being built. */
    private string $currency = 'USD';

    public function __construct(private readonly EntryQuery $entries, private readonly LedgerSummaryService $summary) {}

    /**
     * @param  list<int>|null  $bookIds  null = every book of the business
     * @param  list<string>  $columns  optional columns for all_entries (remarks, contact, category, mode, entered_by, balance)
     *
     * @throws BusinessRuleException when the report would exceed the row cap
     */
    public function build(Business $business, ?Book $book, ?array $bookIds, EntryFilter $filter, string $type, array $columns = []): ReportData
    {
        $base = $this->scope($business, $book, $bookIds, $filter);
        // A report is in one currency: the cashbook's, or the one asked for (the main currency by default) when it
        // spans cashbooks. USD and ZiG are never added together; the other currencies are listed so a screen can offer them.
        $this->currency = $book?->currencyCode($business) ?? $filter->currency ?? $business->currency;
        $others = (clone $base)->toBase()->reorder()->distinct()->orderBy('entries.currency')->pluck('entries.currency')->map(fn ($c): string => (string) $c)->all();
        $base->where('entries.currency', $this->currency);
        $totals = $this->summary->totals((clone $base)->where('entries.is_transfer', false), $business, $this->currency);
        $count = $this->summary->totals($base, $business)['count'];

        $max = (int) config('reports.max_rows', 20000);

        if ($count > $max) {
            throw new BusinessRuleException('report_too_large', "This report would have {$count} entries; the limit is {$max}. Narrow the date range or filters.");
        }

        [$cols, $rows] = $type === 'all_entries'
            ? $this->listing($business, $base, $filter, $columns)
            : $this->grouped($business, $base, $type);

        return new ReportData(
            $type,
            self::TITLES[$type],
            [
                'business' => $business->name,
                'book' => $book?->name,
                'currency' => $this->currency,
                'currencies' => array_values(array_unique([$this->currency, ...$others])),
                'generated_by' => Auth::user()?->name,
                'period' => $this->period($filter),
                'generated_at' => now()->setTimezone($business->timezone)->format('Y-m-d H:i'),
            ],
            ['cash_in' => $this->money($totals['cash_in'], $business), 'cash_out' => $this->money($totals['cash_out'], $business), 'net' => $this->money($totals['net'], $business), 'count' => $totals['count'], 'currency' => $this->currency],
            $cols,
            $rows,
        );
    }

    /**
     * The filtered entry query (all books the caller may see, or one book), for callers that need rows rather than a report.
     *
     * @param  list<int>|null  $bookIds
     * @return Builder<Entry>
     */
    public function query(Business $business, ?Book $book, ?array $bookIds, EntryFilter $filter): Builder
    {
        return $this->scope($business, $book, $bookIds, $filter);
    }

    /**
     * @param  list<int>|null  $bookIds
     * @return Builder<Entry>
     */
    private function scope(Business $business, ?Book $book, ?array $bookIds, EntryFilter $filter): Builder
    {
        if ($book !== null) {
            return $this->entries->for($business, $book, $filter);
        }

        $query = Entry::query()->forBusiness($business);

        if ($bookIds !== null) {
            $query->whereIn('entries.book_id', $bookIds);
        }

        return $this->entries->apply($query, $business, $filter);
    }

    /**
     * @param  Builder<Entry>  $base
     * @param  list<string>  $want
     * @return array{0: list<array{key: string, label: string}>, 1: list<array<string, string|int|null>>}
     */
    private function listing(Business $business, Builder $base, EntryFilter $filter, array $want): array
    {
        $want = $want === [] ? ['remarks', 'contact', 'category', 'mode', 'entered_by', 'balance'] : $want;
        $optional = ['remarks' => 'Remarks', 'contact' => 'Contact', 'category' => 'Category', 'mode' => 'Payment mode', 'entered_by' => 'Entered by'];

        $columns = [['key' => 'date', 'label' => 'Date']];

        foreach ($optional as $key => $label) {
            if (in_array($key, $want, true)) {
                $columns[] = ['key' => $key, 'label' => $label];
            }
        }

        array_push($columns, ['key' => 'cash_in', 'label' => 'Cash in'], ['key' => 'cash_out', 'label' => 'Cash out']);

        if (in_array('balance', $want, true)) {
            $columns[] = ['key' => 'balance', 'label' => 'Balance'];
        }

        // Oldest first, so the running balance reads top to bottom. It starts at zero at the beginning of the report.
        $ordered = (clone $base)->with(['contact', 'category', 'paymentMode', 'creator'])->orderBy('entries.entry_at')->orderBy('entries.id');
        $balance = 0;
        $rows = [];

        foreach ($ordered->cursor() as $entry) {
            /** @var Entry $entry */
            $minor = (int) $entry->amount_minor;
            $in = $entry->type->value === 1 ? $minor : 0;
            $out = $entry->type->value === 2 ? $minor : 0;

            if (! $entry->is_transfer) {
                $balance += $in - $out;
            }

            $rows[] = [
                'date' => $entry->entry_at->setTimezone($business->timezone)->format('Y-m-d H:i'),
                'remarks' => $entry->remarks,
                'contact' => $entry->contact?->name,
                'category' => $entry->category?->name,
                'mode' => $entry->paymentMode?->name,
                'entered_by' => $entry->creator?->name,
                'cash_in' => $in > 0 ? $this->money($in, $business) : null,
                'cash_out' => $out > 0 ? $this->money($out, $business) : null,
                'balance' => $this->money($balance, $business),
            ];
        }

        return [$columns, $rows];
    }

    /**
     * @param  Builder<Entry>  $base
     * @return array{0: list<array{key: string, label: string}>, 1: list<array<string, string|int|null>>}
     */
    private function grouped(Business $business, Builder $base, string $type): array
    {
        $relations = ['contact_wise' => 'contact', 'category_wise' => 'category', 'payment_mode_wise' => 'paymentMode'];
        $query = (clone $base)->where('entries.is_transfer', false)->orderBy('entries.entry_at');

        if (isset($relations[$type])) {
            $query->with($relations[$type]);
        }

        $groups = [];

        foreach ($query->cursor() as $entry) {
            /** @var Entry $entry */
            $label = match ($type) {
                'day_wise' => $entry->entry_at->setTimezone($business->timezone)->format('Y-m-d'),
                'contact_wise' => $entry->contact->name ?? '(no contact)',
                'category_wise' => $entry->category->name ?? '(uncategorised)',
                default => $entry->paymentMode->name ?? '(no payment mode)',
            };

            $groups[$label] ??= ['in' => 0, 'out' => 0, 'count' => 0];
            $groups[$label][$entry->type->value === 1 ? 'in' : 'out'] += (int) $entry->amount_minor;
            $groups[$label]['count']++;
        }

        // Dates run oldest first; the others show the biggest movers first.
        $type === 'day_wise' ? ksort($groups) : uasort($groups, fn (array $a, array $b): int => ($b['in'] + $b['out']) <=> ($a['in'] + $a['out']));

        $rows = [];
        $running = 0;

        foreach ($groups as $label => $g) {
            $running += $g['in'] - $g['out'];
            $rows[] = [
                'label' => (string) $label, 'count' => $g['count'],
                'cash_in' => $this->money($g['in'], $business), 'cash_out' => $this->money($g['out'], $business),
                'net' => $this->money($g['in'] - $g['out'], $business),
                'balance' => $this->money($running, $business),
            ];
        }

        $first = ['day_wise' => 'Date', 'contact_wise' => 'Contact', 'category_wise' => 'Category', 'payment_mode_wise' => 'Payment mode'][$type];
        $columns = [['key' => 'label', 'label' => $first], ['key' => 'count', 'label' => 'Entries'], ['key' => 'cash_in', 'label' => 'Cash in'], ['key' => 'cash_out', 'label' => 'Cash out'], ['key' => 'net', 'label' => 'Net']];

        if ($type === 'day_wise') {
            $columns[] = ['key' => 'balance', 'label' => 'Balance'];
        }

        return [$columns, $rows];
    }

    private function money(int $minor, Business $business): string
    {
        return Money::of($minor, $this->currency)->toDecimalString();
    }

    private function period(EntryFilter $filter): string
    {
        if ($filter->from === null && $filter->to === null) {
            return 'All time';
        }

        return ($filter->from?->toDateString() ?? '…').' to '.($filter->to?->toDateString() ?? '…');
    }
}
