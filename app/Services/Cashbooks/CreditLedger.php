<?php

namespace App\Services\Cashbooks;

use App\Models\Book;
use App\Models\Business;
use App\Models\Contact;
use App\Models\CreditRecord;
use App\Models\User;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who owes the business and whom the business owes. */
class CreditLedger
{
    public const SIDES = ['receivable', 'payable'];

    public function __construct(private readonly EntryService $entries, private readonly AmountParser $parser) {}

    /** @return Collection<int, CreditRecord> oldest first */
    public function records(Business $business, ?Contact $contact = null): Collection
    {
        return CreditRecord::query()->forBusiness($business)
            ->when($contact !== null, fn ($q) => $q->where('contact_id', $contact?->id))
            ->with('entry')->orderBy('happened_on')->orderBy('id')->get()->toBase();
    }

    /**
     * Position of one contact on one side.
     *
     * @param  Collection<int, CreditRecord>  $records  one contact, one side, oldest first
     * @return array{balance: int, overdue: int, due_on: string|null, last_on: string|null}
     */
    public function position(Collection $records, string $today): array
    {
        $left = $this->unsettled($records);
        $charges = $records->where('kind', 'charge');
        $balance = (int) $charges->sum(fn (CreditRecord $r): int => $r->countedMinor())
            - (int) $records->where('kind', 'payment')->sum(fn (CreditRecord $r): int => $r->countedMinor());
        $overdue = 0;
        $dueOn = null;

        foreach ($charges as $charge) {
            $due = $charge->due_on?->toDateString();

            if (($left[$charge->id] ?? 0) === 0 || $due === null) {
                continue;
            }

            $dueOn = $dueOn === null ? $due : min($dueOn, $due);

            if ($due < $today) {
                $overdue += $left[$charge->id];
            }
        }

        return ['balance' => $balance, 'overdue' => $overdue, 'due_on' => $dueOn, 'last_on' => $records->max(fn (CreditRecord $r): string => $r->happened_on->toDateString())];
    }

    /**
     * What is left to pay on each invoice.
     *
     * @param  Collection<int, CreditRecord>  $records  receivable records of one or more contacts, oldest first
     * @return array<int, int> sales document id => amount
     */
    public function owingByDocument(Collection $records): array
    {
        $owing = [];

        foreach ($records->groupBy(fn (CreditRecord $r): string => "{$r->contact_id}:{$r->currency}") as $own) {
            $left = $this->unsettled($own);

            foreach ($own->where('kind', 'charge') as $charge) {
                if ($charge->sales_document_id !== null) {
                    $owing[$charge->sales_document_id] = $left[$charge->id];
                }
            }
        }

        return $owing;
    }

    /**
     * How much of each charge is still unpaid. A payment made against an invoice settles that invoice first; everything
     * else settles the oldest credit first.
     *
     * @param  Collection<int, CreditRecord>  $records  one contact, one side, oldest first
     * @return array<int, int> charge id => amount
     */
    private function unsettled(Collection $records): array
    {
        $left = [];
        $invoices = [];

        foreach ($records->where('kind', 'charge') as $charge) {
            $left[$charge->id] = $charge->countedMinor();

            if ($charge->sales_document_id !== null) {
                $invoices[$charge->sales_document_id] = $charge->id;
            }
        }

        $pool = 0;

        foreach ($records->where('kind', 'payment') as $payment) {
            $amount = $payment->countedMinor();
            $own = $payment->sales_document_id === null ? null : ($invoices[$payment->sales_document_id] ?? null);

            if ($own !== null) {
                $used = min($amount, $left[$own]);
                $left[$own] -= $used;
                $amount -= $used;
            }

            $pool += $amount;
        }

        foreach ($left as $id => $amount) {
            $used = min($pool, $amount);
            $left[$id] -= $used;
            $pool -= $used;
        }

        return $left;
    }

    /**
     * What is owed on one side, per currency, across everyone: never adding USD and ZiG together.
     *
     * @param  Collection<int, CreditRecord>  $records  one side, any contacts and currencies, oldest first
     * @return array<string, array{owed: int, overdue: int, people: int}> currency => totals
     */
    public function totalsByCurrency(Collection $records, string $today): array
    {
        $out = [];

        foreach ($records->groupBy(fn (CreditRecord $r): string => "{$r->contact_id}:{$r->currency}") as $own) {
            $p = $this->position($own->values(), $today);
            $c = (string) $own->first()?->currency;
            $out[$c] ??= ['owed' => 0, 'overdue' => 0, 'people' => 0];

            if ($p['balance'] > 0) {
                $out[$c]['owed'] += $p['balance'];
                $out[$c]['overdue'] += $p['overdue'];
                $out[$c]['people']++;
            }
        }

        ksort($out);

        return $out;
    }

    public function hasBalance(Business $business, Contact $contact): bool
    {
        return $this->records($business, $contact)->groupBy(fn (CreditRecord $r): string => "{$r->side}:{$r->currency}")
            ->contains(fn (Collection $records): bool => $this->position($records, $this->today($business))['balance'] !== 0);
    }

    /**
     * @param  array<string, mixed>  $data  side, kind, amount, happened_on?, due_on?, note?
     * @param  Book|null  $book  a payment is also written into this cashbook
     * @param  array{sales_document_id?: int, receipt_seq?: int, remarks?: string}  $invoice  set for a payment against an invoice
     */
    public function add(Business $business, User $actor, Contact $contact, array $data, ?Book $book = null, ?string $ip = null, array $invoice = []): CreditRecord
    {
        try {
            $currency = strtoupper((string) (($data['currency'] ?? null) ?: ($book?->currencyCode($business) ?? $business->currency)));
            $amount = $this->parser->parse((string) $data['amount'], Currency::of($currency));
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $today = $this->today($business);
        $on = (string) (($data['happened_on'] ?? null) ?: $today);
        $due = $data['kind'] === 'charge' ? (($data['due_on'] ?? null) ?: null) : null;

        if ($due !== null && $due < $on) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be before the date of the credit.']);
        }

        $note = trim((string) ($data['note'] ?? '')) ?: null;

        return DB::transaction(function () use ($business, $actor, $contact, $data, $book, $ip, $invoice, $amount, $currency, $today, $on, $due, $note): CreditRecord {
            $entry = null;

            if ($book !== null && $data['kind'] === 'payment') {
                $entry = $this->entries->create($business, $actor, $book, [
                    'type' => CreditRecord::cashDirection((string) $data['side'])->key(),
                    'amount' => (string) $data['amount'],
                    // Paid today: now. An earlier day: midday on that day, business time.
                    'entry_at' => $on === $today ? null : $on.' 12:00:00',
                    'contact_id' => $contact->ulid,
                    'remarks' => $note ?? $invoice['remarks'] ?? ($data['side'] === 'receivable' ? "Payment from {$contact->name}" : "Payment to {$contact->name}"),
                ], $ip);
            }

            return CreditRecord::create([
                'business_id' => $business->id, 'contact_id' => $contact->id, 'side' => $data['side'], 'kind' => $data['kind'],
                'amount_minor' => $amount, 'currency' => $currency, 'happened_on' => $on, 'due_on' => $due,
                'note' => $note, 'entry_id' => $entry?->id, 'created_by' => $actor->id,
                'sales_document_id' => $invoice['sales_document_id'] ?? null, 'receipt_seq' => $invoice['receipt_seq'] ?? null,
            ]);
        });
    }

    /** Removes the record and, for a payment, the cash entry it made. */
    public function remove(Business $business, User $actor, CreditRecord $record, ?string $ip = null): void
    {
        DB::transaction(function () use ($business, $actor, $record, $ip): void {
            $entry = $record->entry;

            if ($entry !== null && ! $entry->trashed()) {
                $this->entries->delete($business, $actor, $entry, $ip);
            }

            $record->delete();
        });
    }

    public function today(Business $business): string
    {
        return Date::now($business->timezone)->toDateString();
    }
}
