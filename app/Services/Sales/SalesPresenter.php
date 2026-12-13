<?php

namespace App\Services\Sales;

use App\Models\Book;
use App\Models\Business;
use App\Models\CreditRecord;
use App\Models\SalesDocument;
use App\Models\ZimraDevice;
use App\Models\ZimraReceipt;
use App\Services\Businesses\BusinessLogo;
use App\Services\Cashbooks\CreditLedger;
use App\Support\Money\Money;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** One document as the owner's screens, the customer's link and the PDF all read it. */
class SalesPresenter
{
    public function __construct(private readonly SalesService $sales, private readonly CreditLedger $credit) {}

    /**
     * @param  bool  $private  include which cashbook each payment went into (never for the customer's link)
     * @return array<string, mixed>
     */
    public function paper(Business $business, SalesDocument $document, bool $private = false): array
    {
        $owing = $document->kind === 'invoice' && $document->status === 'open' ? $this->sales->owing($business, $document) : 0;
        $money = fn (int $minor): array => Money::of($minor, $document->currency)->toArray();
        $payments = $document->records()->where('kind', 'payment')->with('entry')->orderBy('happened_on')->orderBy('id')->get()
            ->filter(fn (CreditRecord $r): bool => $r->countedMinor() > 0)->values();
        $books = $private ? Book::query()->forBusiness($business)->whereIn('id', $payments->pluck('entry.book_id')->filter()->unique()->all())->get()->keyBy('id') : collect();

        return [
            'kind' => $document->kind,
            'number' => $document->number(),
            'state' => $this->sales->state($document, $owing, $this->credit->today($business)),
            'issue_date' => $document->issue_date->toDateString(),
            'due_date' => $document->due_date?->toDateString(),
            'currency' => $document->currency,
            'items' => array_map(fn (array $l): array => ['product_id' => $l['product_id'] ?? null, 'description' => $l['description'], 'quantity' => $l['quantity'], 'unit_price' => $money($l['unit_price_minor']), 'total' => $money($l['total_minor'])]
                + (array_key_exists('tax_code_id', $l) ? ['tax_code_id' => $l['tax_code_id'], 'tax_name' => $l['tax_name'] ?? 'No tax', 'tax_rate' => $this->sales->percent((int) ($l['tax_rate_bps'] ?? 0)), 'tax' => $money((int) ($l['tax_minor'] ?? 0))] : []), $document->items),
            'subtotal' => $money($document->subtotal_minor),
            'tax_rate' => $this->sales->percent($document->tax_rate_bps),
            'tax' => $money($document->tax_minor),
            // Tax per line: false for documents with one "Tax %", which read exactly as before.
            'line_tax' => $document->hasLineTax(),
            'prices_include_tax' => $document->prices_include_tax,
            'tax_breakdown' => array_map(fn (array $t): array => ['tax_code_id' => $t['tax_code_id'], 'name' => $t['name'], 'rate' => $this->sales->percent($t['rate_bps']), 'kind' => $t['kind'], 'net' => $money($t['net_minor']), 'tax' => $money($t['tax_minor'])], $document->taxBreakdown()),
            'total' => $money($document->total_minor),
            'paid' => $money($document->kind === 'invoice' && $document->status === 'open' ? $document->total_minor - $owing : 0),
            'balance' => $money($owing),
            'notes' => $document->notes,
            'fiscal' => $document->kind === 'invoice' ? $this->fiscal($business, $document) : null,
            'payments' => $payments->map(function (CreditRecord $r) use ($money, $private, $books): array {
                $row = ['id' => $r->ulid, 'receipt' => sprintf('RCT-%04d', $r->receipt_seq), 'amount' => $money($r->countedMinor()), 'happened_on' => $r->happened_on->toDateString(), 'note' => $r->note];
                $book = $private && $r->entry !== null ? $books->get($r->entry->book_id) : null;

                return $private ? $row + ['book' => $book === null ? null : ['id' => $book->ulid, 'name' => $book->name]] : $row;
            })->all(),
        ];
    }

    /**
     * What ZIMRA has been told about an invoice: the numbers and QR code printed on it.
     *
     * @return array<string, mixed>|null
     */
    public function fiscal(Business $business, SalesDocument $document): ?array
    {
        $receipts = ZimraReceipt::query()->forBusiness($business)->where('sales_document_id', $document->id)->where('status', '!=', 'rejected')->orderBy('id')->get()->keyBy('type');
        $invoice = $receipts->get('invoice');

        if ($invoice === null) {
            return null;
        }

        $credit = $receipts->get('credit_note');
        $row = fn (ZimraReceipt $r): array => ['status' => $r->status, 'receipt_no' => $r->receipt_global_no, 'fiscal_day' => $r->fiscal_day_no, 'date' => $r->receipt_date, 'verification_code' => implode('-', str_split($r->verification_code, 4)), 'verify_url' => $r->qr_data, 'qr' => $this->qr($r->qr_data)];

        return $row($invoice) + ['device_id' => ZimraDevice::query()->forBusiness($business)->value('device_id'), 'credit_note' => $credit === null ? null : $row($credit)];
    }

    /** A QR code as an SVG image address, drawn here so nothing leaves the server. */
    private function qr(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(180, 0), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Only what is printed on the document.
     *
     * @return array{business: array<string, mixed>, customer: array{name: string, phone: string|null}, document: array<string, mixed>}
     */
    public function shared(Business $business, SalesDocument $document): array
    {
        $contact = $document->contact()->first();

        return [
            'business' => $business->only(['name', 'address', 'city', 'phone', 'email', 'tax_number', 'registration_number'])
                + ['logo' => app(BusinessLogo::class)->dataUri($business)],
            'customer' => ['name' => (string) $contact?->name, 'phone' => $contact?->phone_e164],
            'document' => $this->paper($business, $document),
        ];
    }
}
