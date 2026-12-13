<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Product;
use App\Models\StockMove;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\StockService;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;

/**
 * Simple stock. Anyone who can see books sees what is in stock; anyone who can add entries can sell it; people who manage
 * reference data set it up, receive stock and correct counts. What things cost, and the profit, need access to totals.
 */
class StockController extends CashbookController
{
    private const AMOUNT = 'regex:/^\d{1,12}(\.\d{1,4})?$/';

    private const QTY = ['required', 'string', 'regex:/^-?\d{1,9}(\.\d{1,3})?$/'];

    public function __construct(private readonly StockService $stock, private readonly BusinessAccess $access) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $costs = $this->access->can($request->user(), $business, 'totals.view');
        $held = $this->stock->onHandAll($business);
        $products = Product::query()->forBusiness($business)
            ->when(! $request->boolean('include_archived'), fn ($q) => $q->whereNull('archived_at'))->orderBy('name')->get();

        $summary = null;

        if ($costs) {
            $active = $products->whereNull('archived_at');
            $month = $this->stock->month($business, Date::now($business->timezone)->format('Y-m'));
            $summary = [
                'products' => $active->count(),
                'low' => $this->stock->low($business)->count(),
                'stock_value' => $this->money($business, (int) $active->sum(fn (Product $p): int => $this->stock->total($held[$p->id] ?? 0, $p->avg_cost_minor))),
                'retail_value' => $this->money($business, (int) $active->sum(fn (Product $p): int => $this->stock->total($held[$p->id] ?? 0, $p->price_minor))),
                'month_sales' => $this->money($business, $month['sales_minor']),
                'month_profit' => $this->money($business, $month['profit_minor']),
            ];
        }

        return response()->json(['data' => [
            'currency' => $business->currency, 'can_see_costs' => $costs, 'summary' => $summary,
            'products' => $products->map(fn (Product $p): array => $this->present($business, $p, $held[$p->id] ?? 0, $costs))->values(),
        ]]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:60'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'price' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'low_at' => ['sometimes', 'nullable', 'string', 'max:15'],
            'opening_qty' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'opening_cost' => ['sometimes', 'nullable', 'string', self::AMOUNT],
        ]);

        $product = $this->stock->create($business, $request->user(), $data, $data['opening_qty'] ?? null, $data['opening_cost'] ?? null);

        return $this->show($request, $business, $product->ulid, 201);
    }

    public function show(Request $request, Business $business, string $product, int $status = 200): JsonResponse
    {
        $model = $this->find($business, $product);
        $costs = $this->access->can($request->user(), $business, 'totals.view');
        $moves = StockMove::query()->forBusiness($business)->where('product_id', $model->id)->with(['entry', 'contact'])->orderByDesc('happened_on')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $this->present($business, $model, $this->stock->onHand($model), $costs) + [
            'moves' => $moves->map(fn (StockMove $m): array => $this->presentMove($business, $m, $costs))->values(),
        ]], $status);
    }

    public function update(Request $request, Business $business, string $product): JsonResponse
    {
        $model = $this->find($business, $product);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:60'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'price' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'low_at' => ['sometimes', 'nullable', 'string', 'max:15'],
        ]);

        $this->stock->update($business, $model, $data);

        return $this->show($request, $business, $product);
    }

    public function archive(Request $request, Business $business, string $product): JsonResponse
    {
        $this->find($business, $product)->update(['archived_at' => now()]);

        return $this->show($request, $business, $product);
    }

    public function unarchive(Request $request, Business $business, string $product): JsonResponse
    {
        $this->find($business, $product)->update(['archived_at' => null]);

        return $this->show($request, $business, $product);
    }

    public function move(Request $request, Business $business, string $product): JsonResponse
    {
        $model = $this->find($business, $product);
        $data = $request->validate([
            'kind' => ['required', 'in:sale,purchase,adjust'],
            'qty' => self::QTY,
            'unit_price' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'unit_cost' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'day' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'book_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_id' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        // Selling is for everyone who can add entries. Receiving stock and correcting counts are for managers.
        if ($data['kind'] !== 'sale') {
            abort_unless($this->access->can($request->user(), $business, 'reference.manage'), 403, 'You do not have permission to do that.');
        }

        $book = empty($data['book_id']) ? null : $this->book($request, $business, $data['book_id'], 'entries.create');
        $contact = empty($data['contact_id']) ? null : Contact::query()->forBusiness($business)->where('ulid', $data['contact_id'])->firstOrFail();

        $this->stock->move($business, $request->user(), $model, ['contact_id' => $contact?->id] + $data, $book, $request->ip());

        return $this->show($request, $business, $product, 201)->setStatusCode(201);
    }

    public function removeMove(Request $request, Business $business, string $product, string $move): Response
    {
        $model = $this->find($business, $product);
        $found = StockMove::query()->forBusiness($business)->where('product_id', $model->id)->where('ulid', $move)->firstOrFail();
        $this->stock->remove($business, $request->user(), $found, $request->ip());

        return response()->noContent();
    }

    private function find(Business $business, string $ulid): Product
    {
        return Product::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array{amount_minor: int, formatted: string} */
    private function money(Business $business, int $minor): array
    {
        return ['amount_minor' => $minor, 'formatted' => Money::of($minor, $business->currency)->toDecimalString()];
    }

    /** @return array<string, mixed> */
    private function present(Business $business, Product $p, int $held, bool $costs): array
    {
        $low = $p->low_at_milli !== null && $held <= $p->low_at_milli;

        return [
            'id' => $p->ulid, 'name' => $p->name, 'sku' => $p->sku, 'unit' => $p->unit,
            'on_hand' => $this->stock->qty($held), 'price' => $this->money($business, $p->price_minor),
            'low_at' => $p->low_at_milli === null ? null : $this->stock->qty($p->low_at_milli), 'low' => $low,
            'archived' => $p->archived_at !== null,
            'cost' => $costs ? $this->money($business, $p->avg_cost_minor) : null,
            'value' => $costs ? $this->money($business, $this->stock->total($held, $p->avg_cost_minor)) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentMove(Business $business, StockMove $m, bool $costs): array
    {
        return [
            'id' => $m->ulid, 'kind' => $m->kind, 'qty' => $this->stock->qty($m->qty_milli), 'date' => $m->happened_on->toDateString(),
            'unit_price' => $m->unit_price_minor === null ? null : $this->money($business, $m->unit_price_minor),
            'unit_cost' => $costs && $m->unit_cost_minor !== null ? $this->money($business, $m->unit_cost_minor) : null,
            'note' => $m->note, 'contact' => $m->contact?->name,
            'in_cashbook' => $m->entry !== null && ! $m->entry->trashed(),
        ];
    }
}
