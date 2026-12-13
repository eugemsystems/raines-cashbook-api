<?php

namespace App\Services\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\User;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Simple stock: what is on hand, what it cost, what it sold for. Quantities are kept in thousandths so that
 * "2.5 kg" is exact. A sale or purchase can also put the money into a cashbook.
 */
class StockService
{
    public function __construct(private readonly EntryService $entries) {}

    /** "2.5" -> 2500. Signed when $signed. */
    public function parseQty(string $value, bool $signed = false): int
    {
        $value = trim($value);

        if (! preg_match($signed ? '/^-?\d{1,9}(\.\d{1,3})?$/' : '/^\d{1,9}(\.\d{1,3})?$/', $value)) {
            throw ValidationException::withMessages(['qty' => 'Enter the quantity as a number, for example 3 or 2.5.']);
        }

        $milli = (int) round(((float) $value) * 1000);

        if ($milli === 0) {
            throw ValidationException::withMessages(['qty' => 'The quantity cannot be zero.']);
        }

        return $milli;
    }

    public function parseMoney(Business $business, string $field, string $value): int
    {
        try {
            return Money::fromDecimal($value, $business->currency)->amountMinor;
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    public function qty(int $milli): string
    {
        $text = ($milli < 0 ? '-' : '').intdiv(abs($milli), 1000);
        $fraction = rtrim(str_pad((string) (abs($milli) % 1000), 3, '0', STR_PAD_LEFT), '0');

        return $fraction === '' ? $text : "{$text}.{$fraction}";
    }

    /** Price of a quantity, to the nearest minor unit. */
    public function total(int $milli, int $unitMinor): int
    {
        return (int) round($milli * $unitMinor / 1000);
    }

    public function onHand(Product $product): int
    {
        return (int) StockMove::query()->where('product_id', $product->id)->sum('qty_milli');
    }

    /** @param array{name: string, sku?: string|null, unit?: string|null, price?: string|null, low_at?: string|null} $data */
    public function create(Business $business, User $actor, array $data, ?string $openingQty = null, ?string $openingCost = null): Product
    {
        $this->assertNameFree($business, $data['name']);

        return DB::transaction(function () use ($business, $actor, $data, $openingQty, $openingCost): Product {
            $product = Product::create(['business_id' => $business->id] + $this->fields($business, $data));

            if ($openingQty !== null && $openingQty !== '') {
                $this->move($business, $actor, $product, ['kind' => 'opening', 'qty' => $openingQty, 'unit_cost' => $openingCost ?: '0']);
            }

            return $product->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Business $business, Product $product, array $data): Product
    {
        if (isset($data['name']) && mb_strtolower($data['name']) !== mb_strtolower($product->name)) {
            $this->assertNameFree($business, $data['name'], $product);
        }

        $product->update($this->fields($business, $data));

        return $product;
    }

    /**
     * @param  array{kind: string, qty: string, unit_price?: string|null, unit_cost?: string|null, day?: string|null, note?: string|null, contact_id?: int|null}  $data
     */
    public function move(Business $business, User $actor, Product $product, array $data, ?Book $book = null, ?string $ip = null): StockMove
    {
        return DB::transaction(function () use ($business, $actor, $product, $data, $book, $ip): StockMove {
            $product = Product::query()->forBusiness($business)->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $kind = $data['kind'];
            $today = Date::now($business->timezone)->toDateString();
            $day = (string) (($data['day'] ?? null) ?: $today);

            if ($day > $today) {
                throw ValidationException::withMessages(['day' => 'That day has not happened yet.']);
            }

            $held = $this->onHand($product);
            $qty = $this->parseQty($data['qty'], $kind === 'adjust');
            $price = null;
            $cost = null;

            if (in_array($kind, ['purchase', 'opening'], true)) {
                $cost = $this->parseMoney($business, 'unit_cost', (string) (($data['unit_cost'] ?? null) ?? ''));
                $newAverage = $held > 0 ? (int) round(($held * $product->avg_cost_minor + $qty * $cost) / ($held + $qty)) : $cost;
                $product->update(['avg_cost_minor' => $newAverage]);
            } elseif ($kind === 'sale') {
                $price = $this->parseMoney($business, 'unit_price', (string) (($data['unit_price'] ?? null) ?: $this->decimal($business, $product->price_minor)));
                $cost = $product->avg_cost_minor;
                $qty = -$qty;
            }

            if ($held + $qty < 0) {
                throw new BusinessRuleException('not_enough_stock', 'Only '.$this->qty($held)." {$product->unit} of {$product->name} in stock.");
            }

            $entry = null;

            if ($book !== null && in_array($kind, ['sale', 'purchase'], true)) {
                $amount = $this->total(abs($qty), (int) ($kind === 'sale' ? $price : $cost));
                $contact = ($data['contact_id'] ?? null) === null ? null : Contact::query()->forBusiness($business)->find($data['contact_id']);

                if ($amount > 0) {
                    $entry = $this->entries->create($business, $actor, $book, array_filter([
                        'type' => $kind === 'sale' ? 'in' : 'out',
                        'amount' => $this->decimal($business, $amount),
                        'entry_at' => $day === $today ? null : $day.' 12:00:00',
                        'contact_id' => $contact?->ulid,
                        'remarks' => ($kind === 'sale' ? 'Sold ' : 'Bought ').$this->qty(abs($qty))." × {$product->name}",
                    ], fn ($v): bool => $v !== null), $ip);
                }
            }

            return StockMove::create([
                'business_id' => $business->id, 'product_id' => $product->id, 'kind' => $kind, 'qty_milli' => $qty,
                'unit_price_minor' => $price, 'unit_cost_minor' => $cost, 'happened_on' => $day,
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'entry_id' => $entry?->id,
                'contact_id' => $data['contact_id'] ?? null, 'created_by' => $actor->id,
            ]);
        });
    }

    /** Takes a movement back, with the cash entry it made. Refused when later movements need that stock. */
    public function remove(Business $business, User $actor, StockMove $move, ?string $ip = null): void
    {
        DB::transaction(function () use ($business, $actor, $move, $ip): void {
            $product = Product::query()->forBusiness($business)->whereKey($move->product_id)->lockForUpdate()->firstOrFail();

            if ($this->onHand($product) - $move->qty_milli < 0) {
                throw new BusinessRuleException('stock_would_go_negative', 'This cannot be removed, because the stock it added has since been sold. Remove the later sales first.');
            }

            $entry = $move->entry;

            if ($entry !== null && ! $entry->trashed()) {
                $this->entries->delete($business, $actor, $entry, $ip);
            }

            $move->delete();
            $this->recomputeCost($product);
        });
    }

    /** Works the average cost out again from every purchase, oldest first. */
    public function recomputeCost(Product $product): void
    {
        $held = 0;
        $average = 0;

        foreach (StockMove::query()->where('product_id', $product->id)->orderBy('happened_on')->orderBy('id')->get() as $move) {
            if (in_array($move->kind, ['purchase', 'opening'], true) && $move->qty_milli > 0) {
                $average = $held > 0 ? (int) round(($held * $average + $move->qty_milli * (int) $move->unit_cost_minor) / ($held + $move->qty_milli)) : (int) $move->unit_cost_minor;
            }

            $held += $move->qty_milli;
        }

        $product->update(['avg_cost_minor' => $average]);
    }

    /**
     * What is on hand for each product.
     *
     * @return array<int, int> product id => thousandths
     */
    public function onHandAll(Business $business): array
    {
        return StockMove::query()->forBusiness($business)->toBase()->selectRaw('product_id, sum(qty_milli) as held')->groupBy('product_id')->pluck('held', 'product_id')
            ->map(fn ($v): int => (int) $v)->all();
    }

    /**
     * Products that are at or below their warning level.
     *
     * @return Collection<int, array{product: Product, held: int}>
     */
    public function low(Business $business): Collection
    {
        $held = $this->onHandAll($business);

        return Product::query()->forBusiness($business)->whereNull('archived_at')->whereNotNull('low_at_milli')->orderBy('name')->get()
            ->map(fn (Product $p): array => ['product' => $p, 'held' => $held[$p->id] ?? 0])
            ->filter(fn (array $row): bool => $row['held'] <= (int) $row['product']->low_at_milli)->values();
    }

    /**
     * Sales and gross profit for one month (Y-m).
     *
     * @return array{sales_minor: int, cost_minor: int, profit_minor: int}
     */
    public function month(Business $business, string $month): array
    {
        $start = Date::parse($month.'-01', $business->timezone)->startOfMonth();
        $sales = 0;
        $cost = 0;

        StockMove::query()->forBusiness($business)->where('kind', 'sale')
            ->whereBetween('happened_on', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->each(function (StockMove $m) use (&$sales, &$cost): void {
                $sales += $this->total(abs($m->qty_milli), (int) $m->unit_price_minor);
                $cost += $this->total(abs($m->qty_milli), (int) $m->unit_cost_minor);
            });

        return ['sales_minor' => $sales, 'cost_minor' => $cost, 'profit_minor' => $sales - $cost];
    }

    public function decimal(Business $business, int $minor): string
    {
        return Money::of($minor, $business->currency)->toDecimalString();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(Business $business, array $data): array
    {
        $out = [];
        isset($data['name']) && $out['name'] = trim($data['name']);
        array_key_exists('sku', $data) && $out['sku'] = trim((string) $data['sku']) ?: null;
        array_key_exists('unit', $data) && $out['unit'] = trim((string) $data['unit']) ?: 'each';
        isset($data['price']) && $data['price'] !== '' && $out['price_minor'] = $this->parseMoney($business, 'price', (string) $data['price']);

        if (array_key_exists('low_at', $data)) {
            $out['low_at_milli'] = ($data['low_at'] ?? null) === null || $data['low_at'] === '' ? null : $this->qtyOrZero((string) $data['low_at']);
        }

        return $out;
    }

    private function qtyOrZero(string $value): int
    {
        if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', trim($value))) {
            throw ValidationException::withMessages(['low_at' => 'Enter the warning level as a number, for example 5.']);
        }

        return (int) round(((float) $value) * 1000);
    }

    private function assertNameFree(Business $business, string $name, ?Product $except = null): void
    {
        $taken = Product::query()->forBusiness($business)->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except?->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have a product with that name.']);
        }
    }
}
