<?php

namespace App\Services\Reports;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Paste\PastedTextParser;
use App\Support\Money\Money;

/**
 * Month by month and day by day: revenue, expenses, profit and where the money went by category.
 *
 * Two kinds of money are not trading results and are shown apart, recognised by category name:
 * a balance brought forward is not revenue, and cash collected or banked is not an expense.
 * Transfers between your own accounts are left out altogether.
 */
class DetailedReport
{
    private string $currency = 'USD';

    public function __construct(private readonly ReportBuilder $builder) {}

    /**
     * @param  list<int>|null  $bookIds
     * @return array<string, mixed>
     */
    public function build(Business $business, ?Book $book, ?array $bookIds, EntryFilter $filter): array
    {
        // One currency per report: the cashbook's, else the one asked for, else the main currency.
        $this->currency = $book?->currencyCode($business) ?? $filter->currency ?? $business->currency;
        $query = $this->builder->query($business, $book, $bookIds, $filter)->where('entries.is_transfer', false)->where('entries.currency', $this->currency);
        $max = (int) config('reports.max_rows', 20000);

        if ((clone $query)->count() > $max) {
            throw new BusinessRuleException('report_too_large', "This report has more than {$max} entries. Choose a shorter period.");
        }

        $total = $this->bucket();
        $months = [];

        foreach ($query->with('category')->orderBy('entries.entry_at')->orderBy('entries.id')->cursor() as $entry) {
            /** @var Entry $entry */
            $day = $entry->entry_at->setTimezone($business->timezone)->format('Y-m-d');
            $month = substr($day, 0, 7);
            $months[$month] ??= $this->bucket() + ['days' => []];
            $months[$month]['days'][$day] ??= $this->bucket();

            $this->add($total, $entry);
            $this->add($months[$month], $entry);
            $this->add($months[$month]['days'][$day], $entry);
        }

        krsort($months);
        $out = [];

        foreach ($months as $month => $m) {
            krsort($m['days']);
            $days = [];

            foreach ($m['days'] as $day => $d) {
                $days[] = ['date' => $day] + $this->present($d, $business);
            }

            $out[] = ['month' => $month] + $this->present($m, $business) + ['days' => $days];
        }

        return ['currency' => $this->currency, 'totals' => $this->present($total, $business), 'months' => $out];
    }

    /** @return array<string, mixed> */
    private function bucket(): array
    {
        return ['revenue' => 0, 'expenses' => 0, 'collections' => 0, 'brought_forward' => 0, 'count' => 0, 'income' => [], 'spending' => []];
    }

    /** @param array<string, mixed> $bucket */
    private function add(array &$bucket, Entry $entry): void
    {
        $minor = (int) $entry->amount_minor;
        $in = $entry->type->value === 1;
        $name = $entry->category?->name;
        $apart = mb_strtolower((string) $name) === mb_strtolower($in ? PastedTextParser::BROUGHT_FORWARD : PastedTextParser::COLLECTION);
        $field = $in ? ($apart ? 'brought_forward' : 'revenue') : ($apart ? 'collections' : 'expenses');

        $bucket[$field] += $minor;
        $bucket['count']++;

        if (! $apart) {
            $side = $in ? 'income' : 'spending';
            $label = $name ?? 'No Category';
            $bucket[$side][$label] = ($bucket[$side][$label] ?? 0) + $minor;
        }
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private function present(array $b, Business $business): array
    {
        $money = fn (int $minor): string => Money::of($minor, $this->currency)->toDecimalString();
        $list = function (array $side) use ($money): array {
            arsort($side);
            $sum = array_sum($side);

            return array_map(fn (string|int $name, int $minor): array => ['name' => (string) $name, 'amount' => $money($minor), 'percent' => $sum > 0 ? round($minor * 100 / $sum, 1) : 0], array_keys($side), array_values($side));
        };

        return [
            'revenue' => $money($b['revenue']),
            'expenses' => $money($b['expenses']),
            'profit' => $money($b['revenue'] - $b['expenses']),
            'collections' => $money($b['collections']),
            'brought_forward' => $money($b['brought_forward']),
            'net_cash' => $money($b['revenue'] + $b['brought_forward'] - $b['expenses'] - $b['collections']),
            'count' => $b['count'],
            'income' => $list($b['income']),
            'spending' => $list($b['spending']),
        ];
    }
}
