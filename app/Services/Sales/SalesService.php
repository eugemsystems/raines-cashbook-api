<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Contact;
use App\Models\CreditRecord;
use App\Models\Product;
use App\Models\SalesDocument;
use App\Models\StockMove;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Cashbooks\CreditLedger;
use App\Services\Cashbooks\StockService;
use App\Services\Zimra\ZimraService;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quotes and invoices. An invoice is also a credit record, so it appears under Who owes me and its payments,
 * reminders and cashbook entries work the same way as any other credit.
 */
class SalesService
{

    private const MAX_TOTAL = 100_000_000_000_000;

    public function __construct(private readonly CreditLedger $credit, private readonly StockService $stock, private readonly ZimraService $zimra) {}

    /** @param array<string, mixed> $data */
    public function create(Business $business, User $actor, Contact $contact, array $data, ?SalesDocument $quote = null): SalesDocument
    {
        $columns = $this->columns($business, $data, $this->currencyFor($business, $contact, $data['currency'] ?? null));

        $document = DB::transaction(function () use ($business, $actor, $contact, $data, $columns, $quote): SalesDocument {
            $this->lockBusiness($business);
            // Turning a quote into its invoice is not a new document as far as the plan is concerned.
            $kind = (string) $data['kind'];
            $seq = (int) SalesDocument::withTrashed()->forBusiness($business)->where('kind', $kind)->max('seq') + 1;

            $document = SalesDocument::create($columns + [
                'business_id' => $business->id, 'contact_id' => $contact->id, 'kind' => $kind, 'seq' => $seq, 'status' => 'open',
                'share_token' => Str::random(40), 'quote_id' => $quote?->id, 'created_by' => $actor->id,
            ]);

            if ($kind === 'invoice') {
                $this->charge($business, $actor, $document);
                $this->syncStock($business, $actor, $document);
            }

            return $document;
        });

        // Outside the transaction: ZIMRA being slow or down must never stop an invoice being made.
        $document->kind === 'invoice' && $this->zimra->auto($business, $document);

        return $document;
    }

    /** @param array<string, mixed> $data */
    public function update(Business $business, User $actor, SalesDocument $document, Contact $contact, array $data): SalesDocument
    {
        $columns = $this->columns($business, $data, $this->currencyFor($business, $contact, $data['currency'] ?? $document->currency));

        return DB::transaction(function () use ($business, $actor, $document, $contact, $columns): SalesDocument {
            $document = $this->lock($business, $document);

            if (! $this->editable($document)) {
                throw new BusinessRuleException('document_locked', $document->kind === 'invoice' ? 'An invoice with a payment, or a cancelled one, cannot be changed.' : 'This quote has already been invoiced.');
            }

            $document->fill($columns + ['contact_id' => $contact->id])->save();

            if ($document->kind === 'invoice') {
                $document->records()->where('kind', 'charge')->get()->each->delete();
                $this->charge($business, $actor, $document);
                $this->syncStock($business, $actor, $document);
            }

            return $document;
        });
    }

    /**
     * Quotes and invoices made this month (there is no limit, so `limit` is always null).
     *
     * @return array{used: int, limit: int|null}
     */
    public function allowance(Business $business): array
    {
        return ['used' => $this->madeThisMonth($business), 'limit' => null];
    }

    public function madeThisMonth(Business $business): int
    {
        // Cancelled and deleted ones still count, so the allowance cannot be recycled.
        return SalesDocument::withTrashed()->forBusiness($business)->whereNull('quote_id')->where('created_at', '>=', now()->startOfMonth())->count();
    }

    /** `off` stops the customer's link working, `on` brings it back, `new` replaces it with a different one. */
    public function share(Business $business, SalesDocument $document, string $action): SalesDocument
    {
        return DB::transaction(function () use ($business, $document, $action): SalesDocument {
            $document = $this->lock($business, $document);
            $document->forceFill(['share_enabled' => $action !== 'off'] + ($action === 'new' ? ['share_token' => Str::random(40)] : []))->save();

            return $document;
        });
    }

    public function editable(SalesDocument $document): bool
    {
        return $document->kind === 'quote'
            ? $document->status !== 'invoiced'
            : $document->status === 'open' && ! $this->hasPayments($document) && ! $this->zimra->isLocked($document);
    }

    public function setStatus(Business $business, SalesDocument $document, string $status): SalesDocument
    {
        $document = DB::transaction(function () use ($business, $document, $status): SalesDocument {
            $document = $this->lock($business, $document);

            if ($document->kind === 'quote') {
                if ($status === 'void' || $document->status === 'invoiced') {
                    throw new BusinessRuleException('document_locked', 'This quote cannot be changed that way.');
                }
            } else {
                if ($status !== 'void' || $document->status === 'void') {
                    throw new BusinessRuleException('document_locked', 'This invoice cannot be changed that way.');
                }

                if ($this->hasPayments($document)) {
                    throw new BusinessRuleException('invoice_paid', 'Remove the payments on this invoice before cancelling it.');
                }

                $document->records()->where('kind', 'charge')->get()->each->delete();
                // Goods on a cancelled invoice go back on the shelf.
                StockMove::query()->forBusiness($business)->where('sales_document_id', $document->id)->delete();

                // The quote it came from can be invoiced again.
                if ($document->quote_id !== null) {
                    SalesDocument::query()->forBusiness($business)->whereKey($document->quote_id)->update(['status' => 'accepted']);
                }
            }

            $document->forceFill(['status' => $status])->save();

            return $document;
        });

        // A cancelled invoice that ZIMRA knows about is cancelled there too, with a credit note.
        $document->kind === 'invoice' && $status === 'void' && $this->zimra->cancelled($business, $document);

        return $document;
    }

    public function invoiceQuote(Business $business, User $actor, SalesDocument $quote): SalesDocument
    {
        return DB::transaction(function () use ($business, $actor, $quote): SalesDocument {
            $quote = $this->lock($business, $quote);

            if ($quote->kind !== 'quote' || $quote->status === 'invoiced') {
                throw new BusinessRuleException('document_locked', 'This quote has already been invoiced.');
            }

            $invoice = $this->create($business, $actor, $quote->contact()->firstOrFail(), [
                'kind' => 'invoice', 'currency' => $quote->currency, 'issue_date' => $this->credit->today($business), 'due_date' => null, 'notes' => $quote->notes,
                'tax_rate' => $this->percent($quote->tax_rate_bps), 'prices_include_tax' => $quote->prices_include_tax,
                'items' => array_map(fn (array $line): array => [
                    'description' => $line['description'], 'quantity' => $line['quantity'],
                    'unit_price' => Money::of($line['unit_price_minor'], $quote->currency)->toDecimalString(),
                    'product_id' => $line['product_id'] ?? null,
                ] + (array_key_exists('tax_code_id', $line) ? ['tax_code_id' => $line['tax_code_id']] : []), $quote->items),
            ], $quote);

            $quote->forceFill(['status' => 'invoiced'])->save();

            return $invoice;
        });
    }

    public function delete(Business $business, SalesDocument $document): void
    {
        DB::transaction(function () use ($business, $document): void {
            $document = $this->lock($business, $document);

            if ($document->kind !== 'quote' || $document->status === 'invoiced') {
                throw new BusinessRuleException('document_locked', 'Only a quote that has not been invoiced can be deleted. Cancel an invoice instead.');
            }

            $document->delete();
        });
    }

    /** @param array<string, mixed> $data amount, happened_on?, note? */
    public function pay(Business $business, User $actor, SalesDocument $document, array $data, ?Book $book, ?string $ip = null): CreditRecord
    {
        return DB::transaction(function () use ($business, $actor, $document, $data, $book, $ip): CreditRecord {
            $document = $this->lock($business, $document);

            if ($document->kind !== 'invoice' || $document->status !== 'open') {
                throw new BusinessRuleException('document_locked', 'Payments can only be recorded on an open invoice.');
            }

            $owing = $this->owing($business, $document);

            // A ZiG invoice is paid into a ZiG cashbook: never into one in another currency.
            if ($book !== null && $book->currencyCode($business) !== $document->currency) {
                throw new BusinessRuleException('currency_mismatch', "This invoice is in {$document->currency} and that cashbook is in {$book->currencyCode($business)}. Choose a {$document->currency} cashbook, or create one first.");
            }

            $data['currency'] = $document->currency;

            try {
                $amount = Money::fromDecimal((string) $data['amount'], $document->currency)->amountMinor;
            } catch (InvalidAmountException $e) {
                throw ValidationException::withMessages(['amount' => $e->getMessage()]);
            }

            if ($amount > $owing) {
                throw ValidationException::withMessages(['amount' => $owing === 0 ? 'This invoice is already paid.' : 'That is more than is left to pay on this invoice.']);
            }

            $this->lockBusiness($business);
            $receipt = (int) CreditRecord::withTrashed()->forBusiness($business)->max('receipt_seq') + 1;

            return $this->credit->add($business, $actor, $document->contact()->firstOrFail(), ['side' => 'receivable', 'kind' => 'payment'] + $data, $book, $ip, [
                'sales_document_id' => $document->id, 'receipt_seq' => $receipt, 'remarks' => "Payment for {$document->number()}",
            ]);
        });
    }

    /** What is still to be paid on an invoice. */
    public function owing(Business $business, SalesDocument $document): int
    {
        $records = $this->credit->records($business, $document->contact()->firstOrFail())->where('side', 'receivable')->values();

        return $this->credit->owingByDocument($records)[$document->id] ?? 0;
    }

    /** @param int $owing what is left on an invoice */
    public function state(SalesDocument $document, int $owing, string $today): string
    {
        $late = $document->due_date !== null && $document->due_date->toDateString() < $today;

        if ($document->kind === 'quote') {
            return $document->status === 'open' && $late ? 'expired' : $document->status;
        }

        return match (true) {
            $document->status === 'void' => 'void',
            $owing === 0 => 'paid',
            $late => 'overdue',
            $owing < $document->total_minor => 'part_paid',
            default => 'unpaid',
        };
    }

    /** 1500 → "15", 750 → "7.5" */
    public function percent(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.');
    }

    private function hasPayments(SalesDocument $document): bool
    {
        return $document->records()->where('kind', 'payment')->with('entry')->get()->contains(fn (CreditRecord $r): bool => $r->countedMinor() > 0);
    }

    private function charge(Business $business, User $actor, SalesDocument $document): void
    {
        CreditRecord::create([
            'business_id' => $business->id, 'contact_id' => $document->contact_id, 'side' => 'receivable', 'kind' => 'charge',
            'amount_minor' => $document->total_minor, 'currency' => $document->currency, 'happened_on' => $document->issue_date->toDateString(),
            'due_on' => $document->due_date?->toDateString(), 'note' => "Invoice {$document->number()}", 'sales_document_id' => $document->id, 'created_by' => $actor->id,
        ]);
    }

    /** One at a time per business, so numbers are never handed out twice. */
    /**
     * Invoice lines that name a product take that stock off the shelf. Run again on every edit: the old
     * movements go first, so the count always matches what the invoice says now.
     */
    private function syncStock(Business $business, User $actor, SalesDocument $document): void
    {
        StockMove::query()->forBusiness($business)->where('sales_document_id', $document->id)->delete();
        $today = $this->credit->today($business);

        foreach ($document->items as $line) {
            if (empty($line['product_id'])) {
                continue;
            }

            $product = Product::query()->forBusiness($business)->where('ulid', $line['product_id'])->first();

            if ($product === null) {
                continue;
            }

            $move = $this->stock->move($business, $actor, $product, [
                'kind' => 'sale', 'qty' => $line['quantity'],
                'unit_price' => Money::of($line['unit_price_minor'], $document->currency)->toDecimalString(),
                'day' => min($document->issue_date->toDateString(), $today),
                'note' => 'Invoice '.$document->number(),
                'contact_id' => $document->contact_id,
            ]);
            $move->forceFill(['sales_document_id' => $document->id])->save();
        }
    }

    private function lockBusiness(Business $business): void
    {
        Business::query()->whereKey($business->id)->lockForUpdate()->first();
    }

    private function lock(Business $business, SalesDocument $document): SalesDocument
    {
        return SalesDocument::query()->forBusiness($business)->whereKey($document->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * The figures are always worked out here, never taken from the browser.
     *
     * @param  array<string, mixed>  $data  issue_date, due_date?, items[], tax_rate?, notes?
     * @return array<string, mixed>
     */
    /**
     * The document's currency: the one asked for, else what this customer was last invoiced in, else the main currency.
     * It must be one the business works in.
     */
    /**
     * One line's tax from its code. Prices without tax: tax is added on top. Prices with tax: the tax is the part of
     * the line total that is tax, so the customer pays the line total.
     *
     * @param  Collection<string, TaxCode>  $codes
     * @return array{tax_code_id: string|null, tax_name: string, tax_rate_bps: int, tax_kind: string|null, net_minor: int, tax_minor: int}
     */
    private function lineTax(Collection $codes, mixed $ulid, int $total, bool $inclusive, int $i): array
    {
        if ($ulid === null || $ulid === '') {
            return ['tax_code_id' => null, 'tax_name' => 'No tax', 'tax_rate_bps' => 0, 'tax_kind' => null, 'net_minor' => $total, 'tax_minor' => 0];
        }

        $code = $codes->get((string) $ulid);

        if ($code === null || ! $code->is_active) {
            throw ValidationException::withMessages(["items.{$i}.tax_code_id" => 'Choose one of your tax codes.']);
        }

        $bps = in_array($code->kind, ['exempt', 'zero_rated'], true) ? 0 : (int) $code->rate_bps;
        $tax = $inclusive ? intdiv($total * $bps + intdiv(10000 + $bps, 2), 10000 + $bps) : intdiv($total * $bps + 5000, 10000);

        return ['tax_code_id' => $code->ulid, 'tax_name' => $code->name, 'tax_rate_bps' => $bps, 'tax_kind' => $code->kind, 'net_minor' => $inclusive ? $total - $tax : $total, 'tax_minor' => $tax];
    }

    public function currencyFor(Business $business, Contact $contact, ?string $asked): string
    {
        $code = strtoupper(trim((string) ($asked ?: (SalesDocument::query()->forBusiness($business)->where('contact_id', $contact->id)->latest('id')->value('currency') ?? $business->currency))));

        if (! in_array($code, $business->currencies(), true)) {
            if ($asked === null || $asked === '') {
                return $business->currency; // the customer's last currency was since taken off the list
            }

            throw ValidationException::withMessages(['currency' => "Add {$code} under Other currencies used in Business Settings first."]);
        }

        return $code;
    }

    private function columns(Business $business, array $data, string $currencyCode): array
    {
        $issued = (string) $data['issue_date'];
        $due = ($data['due_date'] ?? null) ?: null;

        if ($due !== null && $due < $issued) {
            throw ValidationException::withMessages(['due_date' => 'That date cannot be before the date of the document.']);
        }

        $currency = Currency::of($currencyCode);
        $items = [];
        $subtotal = 0;
        // A tax code per line when the lines say so (even "no tax" as null); otherwise the older single "Tax %".
        $perLine = collect((array) $data['items'])->contains(fn ($line): bool => is_array($line) && array_key_exists('tax_code_id', $line));
        $inclusive = $perLine && (bool) ($data['prices_include_tax'] ?? false);
        $codes = $perLine ? TaxCode::query()->forBusiness($business)->get()->keyBy('ulid') : collect();
        $lineTax = 0;
        $lineNet = 0;

        foreach (array_values((array) $data['items']) as $i => $line) {
            try {
                $price = Money::fromDecimal((string) $line['unit_price'], $currency)->amountMinor;
            } catch (InvalidAmountException $e) {
                throw ValidationException::withMessages(["items.{$i}.unit_price" => $e->getMessage()]);
            }

            [$whole, $part] = array_pad(explode('.', (string) $line['quantity']), 2, '');
            $thousandths = (int) $whole * 1000 + (int) str_pad($part, 3, '0');

            if ($thousandths === 0) {
                throw ValidationException::withMessages(["items.{$i}.quantity" => 'The quantity must be more than zero.']);
            }

            if ($price > 0 && $thousandths > intdiv(self::MAX_TOTAL * 1000, $price)) {
                throw ValidationException::withMessages(["items.{$i}.quantity" => 'That line is too large.']);
            }

            $total = intdiv($thousandths * $price + 500, 1000);
            $subtotal += $total;
            $productUlid = ! empty($line['product_id']) ? (string) $line['product_id'] : null;

            if ($productUlid !== null && ! Product::query()->forBusiness($business)->where('ulid', $productUlid)->exists()) {
                throw ValidationException::withMessages(["items.{$i}.product_id" => 'That product is not in your stock list.']);
            }

            $item = [
                'product_id' => $productUlid,
                'description' => trim((string) $line['description']),
                'quantity' => rtrim(rtrim(sprintf('%d.%03d', intdiv($thousandths, 1000), $thousandths % 1000), '0'), '.'),
                'unit_price_minor' => $price, 'total_minor' => $total,
            ];

            if ($perLine) {
                $item += $this->lineTax($codes, $line['tax_code_id'] ?? null, $total, $inclusive, $i);
                $lineTax += $item['tax_minor'];
                $lineNet += $item['net_minor'];
            }

            $items[] = $item;
        }

        if ($perLine) {
            // Each line has its own tax code; the document's single "Tax %" is not used.
            $bps = 0;
            $tax = $lineTax;
            $subtotal = $lineNet;
        } else {
            $bps = (int) round(((float) ($data['tax_rate'] ?? 0)) * 100);
            $tax = $subtotal > self::MAX_TOTAL ? 0 : intdiv($subtotal * $bps + 5000, 10000);
        }

        if ($subtotal <= 0 || $subtotal + $tax > self::MAX_TOTAL) {
            throw ValidationException::withMessages(['items' => $subtotal <= 0 ? 'The total must be more than zero.' : 'The total is too large.']);
        }

        return [
            'currency' => $currency->code, 'issue_date' => $issued, 'due_date' => $due, 'items' => $items, 'subtotal_minor' => $subtotal, 'tax_rate_bps' => $bps,
            'tax_minor' => $tax, 'total_minor' => $subtotal + $tax, 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'prices_include_tax' => $perLine && $inclusive,
        ];
    }
}
