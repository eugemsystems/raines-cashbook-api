<?php

namespace App\Services\Payments;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\IncomingPayment;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes in what the Raines shop system reports and turns it into cashbook entries once an accountant has checked it.
 * Nothing here writes to a cashbook until `approve()`.
 */
class IncomingPaymentService
{
    public const EVENTS = ['order.cash_received', 'order.payment_received', 'layby.payment_received', 'refund.paid'];

    /** The shop says an earlier report no longer stands (payment failed, refunded, order deleted). */
    public const REVERSAL = 'payment.reversed';

    public function __construct(private readonly EntryService $entries, private readonly AuditLogService $audit) {}

    /**
     * Store one reported payment. Sending the same `id` again changes nothing.
     *
     * @param  array<string, mixed>  $e  event, id, occurred_at, order{number,total,currency,items_count,items[],customer,branch,payment_method}, payment{amount,currency,method,reference,office}, layby{number}, refund{id,reason}
     */
    public function ingest(Business $business, array $e): IncomingPayment
    {
        $existing = IncomingPayment::query()->forBusiness($business)->where('source', 'raines')->where('external_id', (string) $e['id'])->first();

        if ($existing !== null) {
            return $existing;
        }

        $order = (array) ($e['order'] ?? []);
        $pay = (array) ($e['payment'] ?? []);
        $out = $e['event'] === 'refund.paid';

        $payment = IncomingPayment::create([
            'business_id' => $business->id,
            'source' => 'raines',
            'external_id' => (string) $e['id'],
            'event' => $e['event'],
            'direction' => $out ? 'out' : 'in',
            'method' => $this->kind($pay['method'] ?? $order['payment_method'] ?? null),
            'order_number' => isset($order['number']) ? (string) $order['number'] : null,
            'amount' => round((float) $pay['amount'], 2),
            'order_total' => isset($order['total']) ? round((float) $order['total'], 2) : null,
            'currency' => strtoupper((string) ($pay['currency'] ?? $order['currency'] ?? $business->currency)),
            'branch' => $order['branch'] ?? null,
            'customer' => $order['customer'] ?? null,
            'reference' => $pay['reference'] ?? null,
            'description' => $this->describe($e),
            'details' => $e,
            'status' => 'pending',
            'occurred_at' => isset($e['occurred_at']) ? Carbon::parse((string) $e['occurred_at']) : now(),
        ]);

        if (! empty($e['split'])) {
            $this->holdSplit($business, $payment, (array) $e['split']);
        } else {
            $this->replaceEdited($business, $payment);
            $this->flagMismatches($business, $payment);
        }

        return $payment->refresh();
    }

    /**
     * The shop reported the same order again with a different payment method or total (the order was edited): an older
     * report that is still waiting is replaced by the new one. One already posted is left for the mismatch check.
     */
    private function replaceEdited(Business $business, IncomingPayment $p): void
    {
        if ($p->order_number === null || $p->order_total === null || $p->direction !== 'in' || $p->event === 'layby.payment_received') {
            return;
        }

        IncomingPayment::query()->forBusiness($business)->where('order_number', $p->order_number)->where('direction', 'in')
            ->where('event', '!=', 'layby.payment_received')->whereKeyNot($p->id)->whereNull('details->split')->whereIn('status', ['pending', 'flagged'])
            ->where(fn ($q) => $q->whereNull('order_total')->orWhere('order_total', '!=', $p->order_total)) // the same total means another part of one order
            ->get()->each(fn (IncomingPayment $x) => $x->update(['status' => 'rejected', 'decided_at' => now(), 'review_note' => 'Replaced by a newer report of this order (its total changed in the shop).']));
    }

    /**
     * The shop reversed something it reported earlier (the payment failed, was refunded or the order was deleted).
     * A report still waiting is simply rejected. One already posted cannot be undone silently, so an opposite item is
     * raised for the accountant, saying where the original was posted.
     *
     * @param  array<string, mixed>  $e  id, reverses (external id of the original), reason?, occurred_at?
     * @return array{result: string, payment: IncomingPayment|null}
     */
    public function reverse(Business $business, array $e): array
    {
        $own = IncomingPayment::query()->forBusiness($business)->where('source', 'raines')->where('external_id', (string) $e['id'])->first();

        if ($own !== null) {
            return ['result' => 'repeat', 'payment' => $own];
        }

        $original = IncomingPayment::query()->forBusiness($business)->where('source', 'raines')->where('external_id', (string) $e['reverses'])->first();

        if ($original === null) {
            return ['result' => 'unknown', 'payment' => null];
        }

        $why = trim((string) ($e['reason'] ?? '')) ?: 'it no longer stands in the shop';

        if ($original->isOpen()) {
            $original->update(['status' => 'rejected', 'decided_at' => now(), 'review_note' => 'Reversed in the shop: '.$why]);

            return ['result' => 'rejected', 'payment' => $original];
        }

        if ($original->status !== 'approved') {
            return ['result' => 'ignored', 'payment' => $original]; // already rejected
        }

        $book = $original->book_id ? Book::query()->whereKey($original->book_id)->value('name') : null;
        $reversal = IncomingPayment::create([
            'business_id' => $business->id, 'source' => 'raines', 'external_id' => (string) $e['id'], 'event' => self::REVERSAL,
            'direction' => $original->direction === 'in' ? 'out' : 'in', 'method' => $original->method, 'order_number' => $original->order_number,
            'amount' => $original->amount, 'order_total' => $original->order_total, 'currency' => $original->currency, 'branch' => $original->branch,
            'customer' => $original->customer, 'reference' => $original->reference,
            'description' => 'REVERSAL · '.$original->description, 'details' => $e + ['original' => $original->details],
            'status' => 'flagged',
            'flag_reason' => 'Reversal: the shop reversed this payment ('.$why.'). It was already posted'.($book ? ' to '.$book : '').($original->decided_at ? ' on '.$original->decided_at->format('d M Y') : '').'. Post this opposite entry, or correct the original, so the books are right.',
            'occurred_at' => isset($e['occurred_at']) ? Carbon::parse((string) $e['occurred_at']) : now(),
        ]);

        return ['result' => 'raised', 'payment' => $reversal];
    }

    /**
     * Which of these shop ids has this business never received? Lets the shop find and resend what went missing.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function unknownIds(Business $business, array $ids): array
    {
        $known = IncomingPayment::query()->forBusiness($business)->where('source', 'raines')->whereIn('external_id', $ids)->pluck('external_id')->all();

        return array_values(array_diff($ids, $known));
    }

    /**
     * One part of an order the shop says was paid in more than one way. It is held as a split payment so an accountant
     * can separate the parts by hand. A single full-amount report for the same order that is still waiting is replaced
     * by the parts; one that is already posted is left alone and the parts say so.
     *
     * @param  array<string, mixed>  $split
     */
    private function holdSplit(Business $business, IncomingPayment $p, array $split): void
    {
        // A layby payment or a refund names the exact report it replaces; an order is matched by its number.
        $replaces = (string) ($split['replaces'] ?? '');
        $kind = (string) ($split['kind'] ?? 'order');
        $others = IncomingPayment::query()->forBusiness($business)->whereKeyNot($p->id)->whereNull('details->split')->whereIn('status', ['pending', 'flagged', 'approved'])
            ->when($replaces !== '', fn ($q) => $q->where('external_id', $replaces), fn ($q) => $q->where('order_number', $p->order_number)->where('direction', 'in')->where('event', '!=', 'layby.payment_received'))
            ->get();

        $posted = $others->where('status', 'approved')->isNotEmpty();
        $others->filter(fn (IncomingPayment $x): bool => $x->isOpen())->each(fn (IncomingPayment $x) => $x->update(['status' => 'rejected', 'decided_at' => now(), 'review_note' => 'Replaced by the split payment parts.']));

        $what = match ($kind) {
            'layby' => 'a layby payment',
            'refund' => 'a refund',
            default => 'an order',
        };
        $label = match ($kind) {
            'layby' => 'payment total',
            'refund' => 'refund total',
            default => 'order total',
        };
        $reason = 'Split payment: part '.($split['part'] ?? '?').' of '.$what.' paid in more than one way'.(isset($split['order_total']) ? ' ('.$label.' '.number_format((float) $split['order_total'], 2).')' : '').'. Check it with the other parts.'
            .($posted ? ' The full amount was already posted to a cashbook; make sure this is not counted twice.' : '');

        $p->update(['status' => 'flagged', 'flag_reason' => $reason, 'description' => 'SPLIT PAYMENT · '.$p->description]);
    }

    /** cash | bank | card | mobile | wallet, from whatever the shop calls it. */
    public function kind(?string $method): ?string
    {
        $m = strtolower((string) $method);

        return match (true) {
            $m === '' => null,
            in_array($m, ['cod', 'cash', 'office', 'cash_on_delivery'], true) => 'cash',
            in_array($m, ['bank', 'bank_transfer', 'eft'], true) => 'bank',
            in_array($m, ['pese', 'pesepay', 'ecocash', 'mobile', 'mobile_money', 'mobile_wallet', 'pdo_zambia', 'dpo_zambia'], true) => 'mobile',
            $m === 'wallet' => 'wallet',
            default => 'card', // yoco, payfast, paypal, stripe, ...
        };
    }

    /**
     * An order must be paid once, in full, one way. Two ways of paying, or amounts that do not add up to the order,
     * hold every payment of that order for an accountant to look into.
     */
    private function flagMismatches(Business $business, IncomingPayment $p): void
    {
        if ($p->order_number === null || $p->direction !== 'in' || $p->event === 'layby.payment_received') {
            return;
        }

        $all = IncomingPayment::query()->forBusiness($business)->where('order_number', $p->order_number)
            ->where('direction', 'in')->where('event', '!=', 'layby.payment_received')->where('status', '!=', 'rejected')->get();

        $methods = $all->pluck('method')->filter()->unique()->values();
        $sum = round((float) $all->sum('amount'), 2);
        $total = $p->order_total;

        $reason = null;

        if ($methods->count() > 1) {
            $reason = 'Split payment: this order was paid with '.$methods->implode(' and ').'. An accountant must check it.';
        } elseif ($total !== null && abs($sum - (float) $total) > 0.009) {
            $reason = 'Amounts do not match: the order is '.number_format((float) $total, 2).' but '.number_format($sum, 2).' was reported.';
        }

        if ($reason === null) {
            return;
        }

        $all->filter(fn (IncomingPayment $x): bool => $x->isOpen())->each(fn (IncomingPayment $x) => $x->update(['status' => 'flagged', 'flag_reason' => $reason]));
    }

    /**
     * Post it to the chosen cashbook as a real entry.
     *
     * @param  array<string, mixed>  $over  book_id (ulid, required), account_id (ulid), category_id, remarks, note (required when flagged)
     */
    public function approve(Business $business, User $actor, IncomingPayment $p, array $over, ?string $ip): IncomingPayment
    {
        // A rejected payment can still be accepted if the rejection was a mistake; the reason is then required.
        if (! $p->isOpen() && $p->status !== 'rejected') {
            $this->assertOpen($p);
        }

        $wasRejected = $p->status === 'rejected';
        $previous = ['by' => $p->decided_by, 'note' => $p->review_note];

        if ($wasRejected && trim((string) ($over['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'This payment was rejected. Write why you are accepting it now.']);
        }

        if ($p->status === 'flagged' && trim((string) ($over['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'This payment was flagged. Write what you found before approving it.']);
        }

        $book = Book::query()->forBusiness($business)->where('ulid', (string) ($over['book_id'] ?? ''))->whereNull('archived_at')->first()
            ?? throw ValidationException::withMessages(['book_id' => 'Choose the cashbook this money belongs in.']);

        $account = isset($over['account_id'])
            ? MoneyAccount::query()->forBusiness($business)->where('ulid', (string) $over['account_id'])->first()
            : MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('currency', $p->currency)->orderByDesc('is_default')->orderBy('id')->first();
        $account ?? throw new BusinessRuleException('no_account_for_currency', "You have no money account in {$p->currency}. Choose an account.");

        return DB::transaction(function () use ($business, $actor, $p, $book, $account, $over, $ip, $wasRejected, $previous): IncomingPayment {
            $data = ['type' => $p->direction, 'amount' => (string) $p->amount, 'entry_at' => ($p->occurred_at ?? now())->toDateTimeString(), 'account_id' => $account->ulid, 'remarks' => $over['remarks'] ?? $p->description]
                + array_filter([
                    // Unless the accountant picked others: shop sales go under "Sales" and the payment method is the order's.
                    'category_id' => $over['category_id'] ?? $this->defaultCategory($business, $p),
                    'payment_mode_id' => $over['payment_mode_id'] ?? $this->paymentModeFor($business, $p),
                ], fn ($v): bool => $v !== null);
            $entry = $this->entries->create($business, $actor, $book, $data, $ip, 'payments');

            $p->update(['status' => 'approved', 'book_id' => $book->id, 'entry_id' => $entry->id, 'decided_by' => $actor->id, 'decided_at' => now(), 'review_note' => $over['note'] ?? null]);
            \App\Jobs\NotifyRainesOfDecision::dispatch($p->id)->afterCommit();
            $this->audit->record('incoming_payment.approved', $actor, $business, ['payment' => $p->ulid, 'entry' => $entry->ulid, 'flagged' => $p->flag_reason !== null, 'was_rejected' => $wasRejected, 'rejection' => $wasRejected ? $previous : null], $ip);

            return $p;
        });
    }

    /** Money in from the shop is "Sales" (made when the business has none); a refund goes under "Customer refunds" when that exists. */
    private function defaultCategory(Business $business, IncomingPayment $p): ?string
    {
        $named = fn (string $name) => Category::query()->forBusiness($business)->whereNull('archived_at')->whereRaw('lower(name) = ?', [strtolower($name)])->first();

        if ($p->direction === 'out') {
            return $named('Customer refunds')?->ulid;
        }

        $sales = $named('Sales') ?? Category::create([
            'business_id' => $business->id, 'name' => 'Sales', 'kind' => 'in', 'class' => 'income', 'is_seeded' => false,
            'sort' => (int) Category::query()->forBusiness($business)->max('sort') + 1,
        ]);

        return $sales->ulid;
    }

    /**
     * The payment mode that matches how the order was paid: the shop's own name for it (EcoCash, Card...) when the
     * business has a mode of that name, else Cash, Bank, Card, Mobile wallet or Wallet. Made when the business has none.
     */
    private function paymentModeFor(Business $business, IncomingPayment $p): ?string
    {
        $raw = strtolower(trim((string) ($p->details['payment']['method'] ?? $p->details['order']['payment_method'] ?? '')));
        $raw = str_replace(['_', '-'], ' ', $raw);
        $kind = $p->method;

        if ($raw === '' && $kind === null) {
            return null;
        }

        $label = match ($kind) {
            'cash' => 'Cash', 'bank' => 'Bank', 'card' => 'Card', 'mobile' => 'Mobile wallet', 'wallet' => 'Wallet', default => 'Other',
        };
        $names = array_values(array_filter([$raw, match ($kind) {
            'bank' => 'bank transfer', 'mobile' => 'mobile money', default => null,
        }, strtolower($label)]));

        $modes = PaymentMode::query()->forBusiness($business)->whereNull('archived_at')->get(['id', 'ulid', 'name']);

        foreach ($names as $name) {
            if ($found = $modes->first(fn ($m): bool => strtolower($m->name) === $name)) {
                return $found->ulid;
            }
        }

        return PaymentMode::create([
            'business_id' => $business->id, 'name' => $label, 'is_seeded' => false,
            'sort' => (int) PaymentMode::query()->forBusiness($business)->max('sort') + 1,
        ])->ulid;
    }

    public function reject(Business $business, User $actor, IncomingPayment $p, ?string $note, ?string $ip): IncomingPayment
    {
        $this->assertOpen($p);

        if (trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Write why this payment is being rejected, so it can be looked into later.']);
        }

        $p->update(['status' => 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'review_note' => $note]);
        \App\Jobs\NotifyRainesOfDecision::dispatch($p->id)->afterCommit();
        $this->audit->record('incoming_payment.rejected', $actor, $business, ['payment' => $p->ulid, 'note' => $note], $ip);

        return $p;
    }

    private function assertOpen(IncomingPayment $p): void
    {
        if (! $p->isOpen()) {
            throw new BusinessRuleException('incoming_closed', 'That payment was already '.$p->status.'.');
        }
    }

    /** One readable line with everything an accountant needs: order, items, customer, branch, how it was paid. */
    private function describe(array $e): string
    {
        $order = (array) ($e['order'] ?? []);
        $pay = (array) ($e['payment'] ?? []);
        $items = collect((array) ($order['items'] ?? []))->map(fn ($i): string => trim(((string) ($i['name'] ?? 'Item')).' x'.((int) ($i['qty'] ?? 1))))->take(6)->implode(', ');
        $count = $order['items_count'] ?? null;
        $kind = $this->kind($pay['method'] ?? $order['payment_method'] ?? null) ?? 'unknown';

        $head = match ($e['event']) {
            'refund.paid' => 'Refund',
            'layby.payment_received' => 'Layby payment'.(isset($e['layby']['number']) ? ' '.$e['layby']['number'] : ''),
            default => 'Order payment',
        };

        return trim(implode(' · ', array_filter([
            $head,
            isset($order['number']) ? "Order #{$order['number']}" : null,
            $count !== null ? "{$count} item".((int) $count === 1 ? '' : 's').($items !== '' ? " ({$items})" : '') : ($items !== '' ? $items : null),
            ! empty($order['customer']) ? "Customer: {$order['customer']}" : null,
            ! empty($order['branch']) ? "Branch: {$order['branch']}" : null,
            'Paid by '.$kind.(! empty($pay['office']) ? ' at the office' : ''),
            ! empty($pay['reference']) ? "Ref: {$pay['reference']}" : null,
            $e['event'] === 'refund.paid' && ! empty($e['refund']['reason']) ? "Reason: {$e['refund']['reason']}" : null,
        ])));
    }
}
