<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Budget;
use App\Models\Business;
use App\Models\Category;
use App\Services\Cashbooks\BudgetService;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Monthly spending limits per category. Seen by anyone who may see totals; changed by those who manage reference data. */
class BudgetsController extends CashbookController
{
    public function __construct(private readonly BudgetService $budgets) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $query = $request->validate(['month' => ['sometimes', 'date_format:Y-m']]);

        return $this->listing($business, $query['month'] ?? null);
    }

    private function listing(Business $business, ?string $requested): JsonResponse
    {
        $month = $this->budgets->monthOf($business, $requested);

        return response()->json(['data' => [
            'month' => $month,
            'currency' => $business->currency,
            'budgets' => array_map(fn (array $row): array => $this->present($business, $row), $this->budgets->status($business, $month)),
        ]]);
    }

    public function update(Request $request, Business $business, string $category): JsonResponse
    {
        $model = Category::query()->forBusiness($business)->where('ulid', $category)->whereNull('archived_at')->firstOrFail();
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'warn_at' => ['sometimes', 'integer', 'between:50,100'],
        ], ['amount.regex' => 'Enter the limit as a number, for example 500 or 500.50.']);

        $this->budgets->set($business, $model, $data['amount'], (int) ($data['warn_at'] ?? 80));

        return $this->listing($business, null);
    }

    public function destroy(Business $business, string $category): Response
    {
        $model = Category::query()->forBusiness($business)->where('ulid', $category)->firstOrFail();
        Budget::query()->forBusiness($business)->where('category_id', $model->id)->delete();

        return response()->noContent();
    }

    /** @param array{id: string, category: array{id: string, name: string}, limit_minor: int, spent_minor: int, left_minor: int, percent: int, warn_at: int, state: string} $row */
    private function present(Business $business, array $row): array
    {
        $money = fn (int $minor): array => ['amount_minor' => $minor, 'formatted' => Money::of($minor, $business->currency)->toDecimalString()];

        return [
            'id' => $row['id'], 'category' => $row['category'], 'limit' => $money($row['limit_minor']), 'spent' => $money($row['spent_minor']),
            'left' => $money($row['left_minor']), 'percent' => $row['percent'], 'warn_at' => $row['warn_at'], 'state' => $row['state'],
        ];
    }
}
