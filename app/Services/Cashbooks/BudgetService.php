<?php

namespace App\Services\Cashbooks;

use App\Models\Budget;
use App\Models\Business;
use App\Models\Category;
use App\Models\Entry;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

/** Monthly spending limits per category, and how far each month has used them. */
class BudgetService
{
    /** The month a date falls in on the business's own clock, as Y-m. */
    public function monthOf(Business $business, ?string $month = null): string
    {
        return $month ?? Date::now($business->timezone)->format('Y-m');
    }

    /**
     * Every budget with what the month has spent against it. Spending in a category's sub-categories counts too.
     *
     * @return list<array{id: string, category: array{id: string, name: string}, limit_minor: int, spent_minor: int, left_minor: int, percent: int, warn_at: int, state: string}>
     */
    public function status(Business $business, string $month): array
    {
        $budgets = Budget::query()->forBusiness($business)->with('category')->get()->filter(fn (Budget $b): bool => $b->category !== null && $b->category->archived_at === null);

        if ($budgets->isEmpty()) {
            return [];
        }

        $categories = Category::query()->forBusiness($business)->get(['id', 'parent_id']);
        $start = Date::parse($month.'-01', $business->timezone)->startOfDay();
        // A budget is in the main currency, so only spending in that currency counts against it (never ZiG added to USD).
        $spent = Entry::query()->forBusiness($business)->where('type', 2)->where('is_transfer', false)->whereNotNull('category_id')->where('currency', $business->currency)
            ->where('entry_at', '>=', $start->copy()->utc())->where('entry_at', '<', $start->copy()->addMonth()->utc())
            ->toBase()->selectRaw('category_id, sum(amount_minor) as total')->groupBy('category_id')->pluck('total', 'category_id');

        $rows = [];

        foreach ($budgets as $budget) {
            $used = 0;

            foreach ($this->family($categories, $budget->category_id) as $id) {
                $used += (int) ($spent[$id] ?? 0);
            }

            $percent = $budget->amount_minor > 0 ? (int) floor($used * 100 / $budget->amount_minor) : 0;
            $rows[] = [
                'id' => $budget->ulid, 'category' => ['id' => $budget->category->ulid, 'name' => $budget->category->name],
                'limit_minor' => $budget->amount_minor, 'spent_minor' => $used, 'left_minor' => $budget->amount_minor - $used,
                'percent' => $percent, 'warn_at' => $budget->warn_at,
                'state' => $used > $budget->amount_minor ? 'over' : ($percent >= $budget->warn_at ? 'warning' : 'ok'),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['percent'], $a['category']['name']] <=> [$a['percent'], $b['category']['name']]);

        return $rows;
    }

    public function set(Business $business, Category $category, string $amount, int $warnAt): Budget
    {
        if ($category->kind === 'in') {
            throw ValidationException::withMessages(['category' => 'A budget is a limit on spending, so choose a category used for cash out.']);
        }

        try {
            $minor = Money::fromDecimal($amount, $business->currency)->amountMinor;
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        if ($minor <= 0) {
            throw ValidationException::withMessages(['amount' => 'The monthly limit must be more than zero.']);
        }

        return Budget::query()->updateOrCreate(
            ['business_id' => $business->id, 'category_id' => $category->id],
            ['amount_minor' => $minor, 'warn_at' => $warnAt],
        );
    }

    /**
     * The category and every category below it.
     *
     * @param  Collection<int, Category>  $categories
     * @return list<int>
     */
    private function family($categories, int $root): array
    {
        $ids = [$root];

        for ($i = 0; $i < count($ids); $i++) {
            foreach ($categories->where('parent_id', $ids[$i]) as $child) {
                in_array($child->id, $ids, true) || $ids[] = $child->id;
            }
        }

        return $ids;
    }
}
