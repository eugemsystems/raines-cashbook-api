<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Business;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Models\User;
use App\Models\ZimraReceipt;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\CreditLedger;
use App\Services\Sales\SalesPdf;
use App\Services\Sales\SalesPresenter;
use App\Services\Sales\SalesService;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Quotes, invoices and receipts a business issues to its customers. */
class SalesController extends CashbookController
{
    public function __construct(
        private readonly SalesService $sales,
        private readonly SalesPresenter $presenter,
        private readonly CreditLedger $credit,
    ) {}

    public function index(Business $business): JsonResponse
    {
        $today = $this->credit->today($business);
        $owing = $this->credit->owingByDocument($this->credit->records($business)->where('side', 'receivable')->values());
        $documents = SalesDocument::query()->forBusiness($business)->with('contact')->orderByDesc('issue_date')->orderByDesc('id')->get();
        // Per currency: a USD invoice and a ZiG invoice are never added together.
        $byCurrency = [];
        $fiscal = ZimraReceipt::query()->forBusiness($business)->where('type', 'invoice')->where('status', '!=', 'rejected')->pluck('status', 'sales_document_id');

        $rows = $documents->map(function (SalesDocument $d) use ($owing, $today, $fiscal, &$byCurrency): array {
            $left = $d->kind === 'invoice' && $d->status === 'open' ? ($owing[$d->id] ?? 0) : 0;
            $state = $this->sales->state($d, $left, $today);
            $t = $byCurrency[$d->currency] ?? ['unpaid' => 0, 'overdue' => 0, 'open_quotes' => 0];
            $t['unpaid'] += $left;
            $t['overdue'] += $state === 'overdue' ? $left : 0;
            $t['open_quotes'] += $d->kind === 'quote' && in_array($state, ['open', 'accepted'], true) ? $d->total_minor : 0;
            $byCurrency[$d->currency] = $t;

            return [
                'id' => $d->ulid, 'kind' => $d->kind, 'number' => $d->number(), 'state' => $state, 'contact' => $this->contact($d->contact),
                'issue_date' => $d->issue_date->toDateString(), 'due_date' => $d->due_date?->toDateString(),
                'fiscal' => $fiscal[$d->id] ?? null,
                'currency' => $d->currency,
                'total' => Money::of($d->total_minor, $d->currency)->toArray(), 'balance' => Money::of($left, $d->currency)->toArray(),
            ];
        });

        // A new document starts with the wording and tax rate used last time.
        $latest = $documents->sortByDesc('id');
        $notes = fn (string $kind): ?string => $latest->firstWhere('kind', $kind)?->notes;

        return response()->json(['data' => [
            'today' => $today,
            'currency' => $business->currency,
            // Currencies a document may be in (main first), and the tax codes a line may use.
            'currencies' => $business->currencies(),
            'tax_codes' => TaxCode::query()->forBusiness($business)->where('is_active', true)->orderBy('id')->get()
                ->map(fn (TaxCode $t): array => ['id' => $t->ulid, 'name' => $t->name, 'code' => $t->code, 'rate_bps' => $t->rate_bps, 'kind' => $t->kind])->values(),
            // New lines default to Standard tax for a VAT-registered business, otherwise no tax.
            'vat_registered' => (bool) (($business->settings ?? [])['vat_registered'] ?? false),
            'allowance' => $this->sales->allowance($business),
            'default_notes' => ['invoice' => $notes('invoice'), 'quote' => $notes('quote')],
            'default_tax_rate' => $this->sales->percent((int) ($latest->first()->tax_rate_bps ?? 0)),
            // The main currency's totals as before; every currency's in totals_by_currency (main first).
            'totals' => array_map(fn (int $v): array => $this->money($business, $v), $byCurrency[$business->currency] ?? ['unpaid' => 0, 'overdue' => 0, 'open_quotes' => 0]),
            'totals_by_currency' => collect([$business->currency => $byCurrency[$business->currency] ?? ['unpaid' => 0, 'overdue' => 0, 'open_quotes' => 0]] + $byCurrency)
                ->map(fn (array $t, string $c): array => ['currency' => $c] + array_map(fn (int $v): array => Money::of($v, $c)->toArray(), $t))->values(),
            'documents' => $rows->all(),
        ]]);
    }

    public function show(Request $request, Business $business, string $document): JsonResponse
    {
        return $this->present($request->user(), $business, $this->find($business, $document));
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $this->validated($request) + $request->validate(['kind' => ['required', Rule::in(['quote', 'invoice'])]]);
        $document = $this->sales->create($business, $request->user(), $this->customer($business, $data['contact_id']), $data);

        return $this->present($request->user(), $business, $document, 201);
    }

    public function update(Request $request, Business $business, string $document): JsonResponse
    {
        $model = $this->find($business, $document);
        $data = $this->validated($request);
        $model = $this->sales->update($business, $request->user(), $model, $this->customer($business, $data['contact_id']), $data);

        return $this->present($request->user(), $business, $model);
    }

    public function status(Request $request, Business $business, string $document, BusinessAccess $access): JsonResponse
    {
        $model = $this->find($business, $document);
        $status = (string) $request->validate(['status' => ['required', Rule::in(['open', 'accepted', 'declined', 'void'])]])['status'];
        abort_if($status === 'void' && ! $access->can($request->user(), $business, 'reference.manage'), 403, 'You do not have permission to cancel invoices.');

        return $this->present($request->user(), $business, $this->sales->setStatus($business, $model, $status));
    }

    public function convert(Request $request, Business $business, string $document): JsonResponse
    {
        $invoice = $this->sales->invoiceQuote($business, $request->user(), $this->find($business, $document));

        return $this->present($request->user(), $business, $invoice, 201);
    }

    public function link(Request $request, Business $business, string $document): JsonResponse
    {
        $model = $this->find($business, $document);
        $action = (string) $request->validate(['action' => ['required', Rule::in(['on', 'off', 'new'])]])['action'];

        return $this->present($request->user(), $business, $this->sales->share($business, $model, $action));
    }

    public function pdf(Request $request, Business $business, string $document, SalesPdf $printer): Response
    {
        return $printer->response($business, $this->find($business, $document), (string) $request->query('receipt', ''));
    }

    public function destroy(Business $business, string $document): Response
    {
        $this->sales->delete($business, $this->find($business, $document));

        return response()->noContent();
    }

    public function pay(Request $request, Business $business, string $document): JsonResponse
    {
        $model = $this->find($business, $document);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'happened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'book_id' => ['sometimes', 'nullable', 'string'],
        ], ['amount.regex' => 'Enter the amount as a number, for example 25 or 25.50.']);

        $book = filled($data['book_id'] ?? null) ? $this->book($request, $business, (string) $data['book_id'], 'entries.create') : null;
        $this->sales->pay($business, $request->user(), $model, $data, $book, $this->ip($request));

        return $this->present($request->user(), $business, $model->refresh(), 201);
    }

    private function present(User $user, Business $business, SalesDocument $document, int $status = 200): JsonResponse
    {
        $link = fn (?SalesDocument $d): ?array => $d === null ? null : ['id' => $d->ulid, 'number' => $d->number()];
        $related = SalesDocument::query()->forBusiness($business);
        $access = app(BusinessAccess::class);
        $manage = $access->can($user, $business, 'operations.manage');

        return response()->json(['data' => $this->presenter->paper($business, $document, private: true) + [
            'id' => $document->ulid,
            'contact' => $this->contact($document->contact()->first()),
            'share_token' => $document->share_token,
            'share_enabled' => $document->share_enabled,
            'can_manage' => $manage,
            'editable' => $manage && $this->sales->editable($document),
            'can_remove' => $access->can($user, $business, 'reference.manage') && $access->can($user, $business, 'records.delete'),
            'quote' => $document->quote_id === null ? null : $link((clone $related)->find($document->quote_id)),
            'invoice' => $document->kind !== 'quote' ? null : $link((clone $related)->where('quote_id', $document->id)->where('status', '!=', 'void')->first()),
        ]], $status);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'contact_id' => ['required', 'string'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'tax_rate' => ['sometimes', 'nullable', 'string', 'regex:/^(100|\d{1,2}(\.\d{1,2})?)$/'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'prices_include_tax' => ['sometimes', 'boolean'],
            // A tax code per line (null = no tax). Sending it on any line switches the document to tax per line.
            'items.*.tax_code_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.product_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,6}(\.\d{1,3})?$/'],
            'items.*.unit_price' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
        ], [
            'tax_rate.regex' => 'Enter the tax as a percentage, for example 15 or 14.5.',
            'items.*.description.required' => 'Every line needs a description.',
            'items.*.quantity.regex' => 'Enter each quantity as a number, for example 2 or 1.5.',
            'items.*.unit_price.required' => 'Every line needs a price.',
            'items.*.unit_price.regex' => 'Enter each price as a number, for example 25 or 25.50.',
        ]);
    }

    private function find(Business $business, string $ulid): SalesDocument
    {
        return SalesDocument::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function customer(Business $business, string $ulid): Contact
    {
        return Contact::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array{id: string, name: string, phone: string|null, type: string} */
    private function contact(?Contact $contact): array
    {
        return ['id' => (string) $contact?->ulid, 'name' => (string) $contact?->name, 'phone' => $contact?->phone_e164, 'type' => (string) $contact?->type];
    }

    /** @return array<string, mixed> */
    private function money(Business $business, int $minor): array
    {
        return Money::of($minor, $business->currency)->toArray();
    }
}
