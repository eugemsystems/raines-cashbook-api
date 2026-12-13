<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\IncomingPayment;
use App\Services\Payments\IncomingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The accountant's list of money reported by the shop. Gated by `business.can:payments.review` in the routes. */
class IncomingPaymentsController extends Controller
{
    public function __construct(private readonly IncomingPaymentService $payments) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'pending', 'flagged', 'approved', 'rejected', 'all'])]]);
        $status = $data['status'] ?? 'open';
        $q = IncomingPayment::query()->forBusiness($business)->orderByRaw("case status when 'flagged' then 0 when 'pending' then 1 else 2 end")->orderByDesc('id');

        if ($status === 'open') {
            $q->whereIn('status', ['pending', 'flagged']);
        } elseif ($status !== 'all') {
            $q->where('status', $status);
        }

        $rows = $q->paginate(50);
        $names = \App\Models\User::query()->whereIn('id', $rows->getCollection()->pluck('decided_by')->filter()->unique())->pluck('name', 'id');
        $count = fn (string $s): int => IncomingPayment::query()->forBusiness($business)->where('status', $s)->count();

        return response()->json([
            'data' => $rows->getCollection()->map(fn (IncomingPayment $p): array => $this->present($p, $names))->values(),
            'meta' => ['total' => $rows->total(), 'pending' => $count('pending'), 'flagged' => $count('flagged'), 'rejected' => $count('rejected')],
        ]);
    }

    public function approve(Request $request, Business $business, string $payment): JsonResponse
    {
        $over = $request->validate([
            'book_id' => ['required', 'string', 'max:40'],
            'account_id' => ['nullable', 'string', 'max:40'],
            'category_id' => ['nullable', 'string', 'max:40'],
            'payment_mode_id' => ['nullable', 'string', 'max:40'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        return response()->json(['data' => $this->present($this->payments->approve($business, $request->user(), $this->find($business, $payment), $over, $request->ip()))]);
    }

    public function reject(Request $request, Business $business, string $payment): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:300']]);

        return response()->json(['data' => $this->present($this->payments->reject($business, $request->user(), $this->find($business, $payment), $data['note'] ?? null, $request->ip()))]);
    }

    private function find(Business $business, string $ulid): IncomingPayment
    {
        return IncomingPayment::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(IncomingPayment $p, $names = null): array
    {
        return [
            'id' => $p->ulid, 'status' => $p->status, 'flag_reason' => $p->flag_reason, 'event' => $p->event, 'direction' => $p->direction,
            'method' => $p->method, 'order_number' => $p->order_number, 'amount' => $p->amount, 'order_total' => $p->order_total,
            'currency' => $p->currency, 'branch' => $p->branch, 'customer' => $p->customer, 'reference' => $p->reference,
            'description' => $p->description, 'review_note' => $p->review_note, 'occurred_at' => $p->occurred_at?->toIso8601String(),
            'decided_at' => $p->decided_at?->toIso8601String(), 'entry_id' => $p->entry_id,
            'decided_by' => $p->decided_by ? ($names[$p->decided_by] ?? \App\Models\User::query()->whereKey($p->decided_by)->value('name')) : null,
            'info' => $this->info($p),
        ];
    }

    /**
     * The order facts in tidy pieces for the screen (the description line stays as it was).
     *
     * @return array<string, mixed>
     */
    private function info(IncomingPayment $p): array
    {
        $d = (array) $p->details;
        $order = (array) ($d['order'] ?? []);
        $pay = (array) ($d['payment'] ?? []);
        $items = collect((array) ($order['items'] ?? []))->map(fn ($i): array => ['name' => (string) ($i['name'] ?? ''), 'qty' => (int) ($i['qty'] ?? 1)])->values()->all();
        $split = isset($d['split']) ? (array) $d['split'] : null;

        return [
            'items' => $items,
            'items_count' => $order['items_count'] ?? null,
            'customer' => $order['customer'] ?? $p->customer,
            'branch' => $order['branch'] ?? $p->branch,
            'order_method' => $order['payment_method'] ?? null,
            'office' => (bool) ($pay['office'] ?? false),
            'reference' => $pay['reference'] ?? $p->reference,
            'layby_number' => ((array) ($d['layby'] ?? []))['number'] ?? null,
            'refund_reason' => ((array) ($d['refund'] ?? []))['reason'] ?? null,
            'split' => $split === null ? null : ['part' => $split['part'] ?? null, 'of' => $split['of_recorded'] ?? null],
        ];
    }
}
