<?php

namespace App\Services\Businesses;

use App\Models\Book;
use App\Models\Business;
use App\Models\CashUp;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;
use App\Services\Cashbooks\BudgetService;
use App\Services\Cashbooks\CreditLedger;
use App\Services\Cashbooks\LedgerSummaryService;
use App\Services\Cashbooks\StockService;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/** One day of a business in a few lines, for the owner's evening message. */
class DailySummaryService
{
    public function __construct(private readonly LedgerSummaryService $totals, private readonly CreditLedger $credit, private readonly BudgetService $budgets, private readonly StockService $stock) {}

    /** Who is sent the summary: the owner, while their sign-in is in use. */
    public function recipient(Business $business): ?User
    {
        $owner = $business->primaryAdminMembership()?->user;

        return $owner !== null && $owner->deactivated_at === null ? $owner : null;
    }

    /**
     * @param  string  $day  Y-m-d on the business's own clock
     * @return array{subject: string, lines: list<string>, quiet: bool}
     */
    public function compose(Business $business, string $day): array
    {
        $money = fn (int $minor): string => $this->money($minor, $business->currency);
        $start = Date::parse($day, $business->timezone)->startOfDay();
        // Transfers move money between your own accounts: never income or expense.
        $entries = fn (): Builder => Entry::query()->forBusiness($business)->where('entries.is_transfer', false)
            ->where('entries.entry_at', '>=', $start->copy()->utc())
            ->where('entries.entry_at', '<', $start->copy()->addDay()->utc());

        $all = $this->totals->totals($entries(), $business);
        // One line per currency: USD and ZiG are never added together.
        $used = array_values(array_filter($all['by_currency'], fn (array $l): bool => $l['count'] > 0));
        $per = fn (string $key, bool $abs = false): string => implode(' · ', array_map(fn (array $l): string => $this->money($abs ? abs($l[$key]) : $l[$key], $l['currency']), $used));
        $lines = [];

        if ($all['count'] === 0) {
            $lines[] = 'Nothing was recorded in the cashbooks.';
        } elseif (count($used) === 1) {
            $one = $used[0];
            $lines[] = 'Money in: '.$this->money($one['cash_in'], $one['currency']);
            $lines[] = 'Money out: '.$this->money($one['cash_out'], $one['currency']);
            $lines[] = ($one['net'] < 0 ? 'Down on the day: ' : 'Up on the day: ').$this->money(abs($one['net']), $one['currency']);
            $lines[] = 'Entries recorded: '.$all['count'];
        } else {
            $lines[] = 'Money in: '.$per('cash_in');
            $lines[] = 'Money out: '.$per('cash_out');
            $lines[] = 'On the day: '.implode(' · ', array_map(fn (array $l): string => ($l['net'] < 0 ? 'down ' : 'up ').$this->money(abs($l['net']), $l['currency']), $used));
            $lines[] = 'Entries recorded: '.$all['count'];
        }

        $books = Book::query()->forBusiness($business)->oldest('id')->get();
        $byBook = [];

        foreach ($books as $book) {
            $own = $this->totals->totals($entries()->where('entries.book_id', $book->id), $business, $book->currencyCode($business));
            $own['count'] > 0 && $byBook[$book->id] = $own;
        }

        if (count($byBook) > 1) {
            foreach ($books as $book) {
                if (isset($byBook[$book->id])) {
                    $cur = $byBook[$book->id]['currency'];
                    $lines[] = "{$book->name}: in {$this->money($byBook[$book->id]['cash_in'], $cur)}, out {$this->money($byBook[$book->id]['cash_out'], $cur)}";
                }
            }
        }

        $spent = $entries()->where('entries.type', 2)->whereNotNull('entries.category_id')->toBase()
            ->selectRaw('entries.category_id as category, entries.currency as currency, sum(entries.amount_minor) as total')
            ->groupBy('entries.category_id', 'entries.currency')->orderByDesc('total')->limit(3)->get();

        if ($spent->isNotEmpty()) {
            $names = Category::query()->forBusiness($business)->whereIn('id', $spent->pluck('category'))->pluck('name', 'id');
            $lines[] = 'Biggest spending: '.$spent->map(fn (object $r): string => ($names[$r->category] ?? 'Other').' '.$this->money((int) $r->total, (string) $r->currency))->implode(', ');
        }

        $counted = CashUp::query()->forBusiness($business)->whereDate('day', $day)->get()->keyBy('book_id');

        foreach ($books as $book) {
            $count = $counted->get($book->id);

            if ($count !== null) {
                $off = $count->differenceMinor();
                $cur = $count->currency;
                $result = $off === 0 ? 'the till balanced' : ($off < 0 ? 'SHORT by '.$this->money(-$off, $cur) : 'over by '.$this->money($off, $cur));
                $lines[] = "Cash-up, {$book->name}: {$result} (counted {$this->money($count->counted_minor, $cur)})";
            } elseif (isset($byBook[$book->id]) && CashUp::query()->forBusiness($business)->where('book_id', $book->id)->exists()) {
                $lines[] = "{$book->name} has not been cashed up.";
            }
        }

        $limits = collect($this->budgets->status($business, substr($day, 0, 7)));

        foreach (['over' => 'Over budget this month', 'warning' => 'Close to the budget'] as $state => $label) {
            $named = $limits->where('state', $state)->map(fn (array $b): string => $state === 'over'
                ? "{$b['category']['name']} {$money($b['spent_minor'])} of {$money($b['limit_minor'])}"
                : "{$b['category']['name']} {$b['percent']}% used")->implode(', ');
            $named !== '' && $lines[] = "{$label}: {$named}";
        }

        $low = $this->stock->low($business);

        if ($low->isNotEmpty()) {
            $lines[] = 'Running low on stock: '.$low->take(8)->map(fn (array $r): string => "{$r['product']->name} (".$this->stock->qty(max(0, $r['held'])).' left)')->implode(', ').($low->count() > 8 ? ' and '.($low->count() - 8).' more' : '');
        }

        // Balances are as they stand now: a summary is written the same evening.
        $records = $this->credit->records($business);

        foreach (['receivable' => 'Owed to you', 'payable' => 'You owe'] as $side => $label) {
            $parts = [];

            foreach ($this->credit->totalsByCurrency($records->where('side', $side), $day) as $currency => $t) {
                $t['owed'] > 0 && $parts[] = $this->money($t['owed'], $currency).($t['overdue'] > 0 ? " ({$this->money($t['overdue'], $currency)} overdue)" : '');
            }

            $parts !== [] && $lines[] = "{$label}: ".implode(' · ', $parts);
        }

        $subject = $business->name.', '.$start->format('D j M').': '
            .($all['count'] === 0 ? 'nothing recorded' : "in {$per('cash_in')}, out {$per('cash_out')}");

        return ['subject' => $subject, 'lines' => $lines, 'quiet' => $all['count'] === 0 && $counted->isEmpty()];
    }

    private function money(int $minor, string $currency): string
    {
        [$whole, $cents] = array_pad(explode('.', Money::of($minor, $currency)->toDecimalString(), 2), 2, null);
        $whole = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return $currency.' '.$whole.($cents === null ? '' : '.'.$cents);
    }
}
