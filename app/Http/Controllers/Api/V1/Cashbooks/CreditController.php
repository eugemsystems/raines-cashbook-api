<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Contact;
use App\Models\CreditRecord;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\CreditLedger;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** "Who owes me": credit given to customers and taken from suppliers. */
class CreditController extends CashbookController
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /** Everyone with credit on record, and the totals. */
    public function index(Business $business): JsonResponse
    {
        $today = $this->ledger->today($business);
        $contacts = Contact::query()->forBusiness($business)->get()->keyBy('id');
        // Totals per side and currency: USD and ZiG owed are never added together.
        $byCurrency = array_fill_keys(CreditLedger::SIDES, []);
        $people = [];

        foreach ($this->ledger->records($business)->groupBy(fn (CreditRecord $r): string => "{$r->contact_id}:{$r->side}:{$r->currency}") as $records) {
            $first = $records->first();
            $contact = $first === null ? null : $contacts->get($first->contact_id);

            // A deleted contact is only possible once nothing is outstanding.
            if ($first === null || $contact === null) {
                continue;
            }

            $position = $this->ledger->position($records, $today);
            $currency = $first->currency;

            if ($position['balance'] > 0) {
                $t = $byCurrency[$first->side][$currency] ?? ['outstanding' => 0, 'overdue' => 0, 'people' => 0];
                $t['outstanding'] += $position['balance'];
                $t['overdue'] += $position['overdue'];
                $t['people']++;
                $byCurrency[$first->side][$currency] = $t;
            }

            $people[] = ['contact' => $this->contact($contact), 'side' => $first->side, 'currency' => $currency] + $this->present($currency, $position);
        }

        $empty = ['outstanding' => 0, 'overdue' => 0, 'people' => 0];
        $show = fn (array $t, string $currency): array => ['currency' => $currency, 'outstanding' => Money::of($t['outstanding'], $currency)->toArray(), 'overdue' => Money::of($t['overdue'], $currency)->toArray(), 'people' => $t['people']];

        // Overdue first, then the largest balances.
        usort($people, fn (array $a, array $b): int => [$b['overdue']['amount_minor'], $b['balance']['amount_minor']] <=> [$a['overdue']['amount_minor'], $a['balance']['amount_minor']]);

        return response()->json(['data' => [
            'today' => $today,
            // The main currency's totals, as before; every currency's in totals_by_currency (main currency first).
            'totals' => array_map(fn (array $sides): array => array_diff_key($show($sides[$business->currency] ?? $empty, $business->currency), ['currency' => true]), $byCurrency),
            'totals_by_currency' => array_map(function (array $sides) use ($business, $show, $empty): array {
                $sides = [$business->currency => $sides[$business->currency] ?? $empty] + $sides;

                return array_values(array_map($show, $sides, array_keys($sides)));
            }, $byCurrency),
            'people' => $people,
        ]]);
    }

    /** One person's history. */
    public function show(Request $request, Business $business, string $contact): JsonResponse
    {
        return response()->json(['data' => $this->history($request->user(), $business, $this->find($business, $contact))]);
    }

    public function store(Request $request, Business $business, string $contact): JsonResponse
    {
        $model = $this->find($business, $contact);
        $data = $request->validate([
            'side' => ['required', Rule::in(CreditLedger::SIDES)],
            'kind' => ['required', Rule::in(['charge', 'payment'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'happened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'book_id' => ['sometimes', 'nullable', 'string', 'prohibited_unless:kind,payment'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
        ], ['amount.regex' => 'Enter the amount as a number, for example 25 or 25.50.']);

        $book = filled($data['book_id'] ?? null) ? $this->book($request, $business, (string) $data['book_id'], 'entries.create') : null;
        $currency = strtoupper((string) (($data['currency'] ?? null) ?: ($book?->currencyCode($business) ?? $business->currency)));

        if (! in_array($currency, $business->currencies(), true)) {
            throw ValidationException::withMessages(['currency' => "Add {$currency} under Other currencies used in Business Settings first."]);
        }

        if ($book !== null && $book->currencyCode($business) !== $currency) {
            throw ValidationException::withMessages(['book_id' => "That cashbook is in {$book->currencyCode($business)}. Choose a {$currency} cashbook, or create one first."]);
        }

        $data['currency'] = $currency;
        $this->ledger->add($business, $request->user(), $model, $data, $book, $this->ip($request));

        return response()->json(['data' => $this->history($request->user(), $business, $model)], 201);
    }

    public function destroy(Request $request, Business $business, string $contact, string $record, BusinessAccess $access): Response
    {
        $model = $this->find($business, $contact);
        $found = CreditRecord::query()->forBusiness($business)->where('contact_id', $model->id)->where('ulid', $record)->with('entry')->firstOrFail();

        if ($found->kind === 'charge' && $found->salesDocument !== null) {
            throw new BusinessRuleException('belongs_to_invoice', "This is invoice {$found->salesDocument->number()}. Cancel the invoice to remove it.");
        }

        if ($found->entry !== null && ! $found->entry->trashed()) {
            abort_unless($access->canModifyEntry($request->user(), $business, $found->entry, 'delete'), 403, 'This payment is also in a cashbook, and you do not have permission to delete that entry.');
        }

        $this->ledger->remove($business, $request->user(), $found, $this->ip($request));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function history(User $user, Business $business, Contact $contact): array
    {
        $records = $this->ledger->records($business, $contact);
        $invoices = SalesDocument::query()->forBusiness($business)->whereIn('id', $records->pluck('sales_document_id')->filter()->unique()->all())->get()->keyBy('id');
        $today = $this->ledger->today($business);
        $books = Book::query()->forBusiness($business)->whereIn('id', $records->pluck('entry.book_id')->filter()->unique()->all())->get()->keyBy('id');
        $sides = [];

        $perCurrency = [];

        foreach (CreditLedger::SIDES as $side) {
            $own = $records->where('side', $side);
            $sides[$side] = $this->present($business->currency, $this->ledger->position($own->where('currency', $business->currency)->values(), $today));

            foreach ($own->groupBy('currency') as $currency => $list) {
                $perCurrency[$side][] = ['currency' => (string) $currency] + $this->present((string) $currency, $this->ledger->position($list->values(), $today));
            }
        }

        return [
            'contact' => $this->contact($contact),
            'today' => $today,
            // The main currency's position, as before; every currency in sides_by_currency.
            'sides' => $sides,
            'sides_by_currency' => $perCurrency,
            'can_remove' => app(BusinessAccess::class)->can($user, $business, 'reference.manage') && app(BusinessAccess::class)->can($user, $business, 'records.delete'),
            'records' => $records->reverse()->values()->map(function (CreditRecord $r) use ($books, $invoices): array {
                $entry = $r->entry !== null && ! $r->entry->trashed() ? $r->entry : null;
                $book = $entry === null ? null : $books->get($entry->book_id);

                return [
                    'id' => $r->ulid,
                    'side' => $r->side,
                    'kind' => $r->kind,
                    // A payment that is in a cashbook shows what that entry says now.
                    'amount' => Money::of($entry === null ? $r->amount_minor : $entry->amount_minor, $r->currency)->toArray(),
                    'counted' => $r->entry_id === null || $r->countedMinor() > 0,
                    'happened_on' => $r->happened_on->toDateString(),
                    'due_on' => $r->due_on?->toDateString(),
                    'note' => $r->note,
                    'book' => $book === null ? null : ['id' => $book->ulid, 'name' => $book->name],
                    'invoice' => ($invoice = $invoices->get($r->sales_document_id)) === null ? null : ['id' => $invoice->ulid, 'number' => $invoice->number()],
                ];
            })->all(),
        ];
    }

    private function find(Business $business, string $ulid): Contact
    {
        return Contact::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array{id: string, name: string, phone: string|null, type: string} */
    private function contact(Contact $contact): array
    {
        return ['id' => $contact->ulid, 'name' => $contact->name, 'phone' => $contact->phone_e164, 'type' => $contact->type];
    }

    /**
     * @param  array{balance: int, overdue: int, due_on: string|null, last_on: string|null}  $position
     * @return array<string, mixed>
     */
    private function present(string $currency, array $position): array
    {
        return ['balance' => Money::of($position['balance'], $currency)->toArray(), 'overdue' => Money::of($position['overdue'], $currency)->toArray(), 'due_on' => $position['due_on'], 'last_on' => $position['last_on']];
    }
}
