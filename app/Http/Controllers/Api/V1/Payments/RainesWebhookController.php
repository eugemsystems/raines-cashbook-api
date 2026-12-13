<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Payments\IncomingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Where the Raines shop system reports money. Signed with a shared secret (HMAC-SHA256 of the raw body in
 * `X-Signature: sha256=...`); no user, no session. Reports land in the Incoming list; nothing is posted yet.
 */
class RainesWebhookController extends Controller
{
    public function __invoke(Request $request, IncomingPaymentService $payments): JsonResponse
    {
        $secret = (string) config('services.raines.secret');
        abort_if($secret === '', 503, 'The Raines link is not set up.');

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless(hash_equals($expected, (string) $request->header('X-Signature')), 401, 'Bad signature.');

        $business = Business::query()->where('ulid', (string) config('services.raines.business'))->first();
        abort_if($business === null, 503, 'The Raines link has no business to post to.');

        if ($request->input('event') === IncomingPaymentService::REVERSAL) {
            return $this->reversal($request, $payments, $business);
        }

        $v = Validator::make($request->all(), [
            'event' => ['required', Rule::in(IncomingPaymentService::EVENTS)],
            'id' => ['required', 'string', 'max:120'],
            'occurred_at' => ['nullable', 'date'],
            'payment.amount' => ['required', 'numeric', 'gt:0'],
            'payment.currency' => ['nullable', 'string', 'size:3'],
            'payment.method' => ['nullable', 'string', 'max:40'],
            'payment.reference' => ['nullable', 'string', 'max:160'],
            'payment.office' => ['nullable', 'boolean'],
            'order.number' => ['nullable', 'string', 'max:60'],
            'order.total' => ['nullable', 'numeric'],
            'order.currency' => ['nullable', 'string', 'size:3'],
            'order.items_count' => ['nullable', 'integer', 'min:0'],
            'order.items' => ['nullable', 'array', 'max:200'],
            'order.customer' => ['nullable', 'string', 'max:160'],
            'order.branch' => ['nullable', 'string', 'max:80'],
            'order.payment_method' => ['nullable', 'string', 'max:40'],
        ]);

        if ($v->fails()) {
            return response()->json(['message' => 'Invalid event.', 'errors' => $v->errors()], 422);
        }

        $p = $payments->ingest($business, $request->all());

        return response()->json(['data' => ['id' => $p->ulid, 'status' => $p->status]], $p->wasRecentlyCreated ? 201 : 200);
    }

    private function reversal(Request $request, IncomingPaymentService $payments, Business $business): JsonResponse
    {
        $v = Validator::make($request->all(), ['id' => ['required', 'string', 'max:120'], 'reverses' => ['required', 'string', 'max:120'], 'reason' => ['nullable', 'string', 'max:300'], 'occurred_at' => ['nullable', 'date']]);

        if ($v->fails()) {
            return response()->json(['message' => 'Invalid event.', 'errors' => $v->errors()], 422);
        }

        $r = $payments->reverse($business, $request->all());

        return response()->json(['data' => ['result' => $r['result'], 'id' => $r['payment']?->ulid, 'status' => $r['payment']?->status]], $r['result'] === 'raised' ? 201 : 200);
    }

    /** The shop asks which of its ids this business has never received (signed like the reports). */
    public function check(Request $request, IncomingPaymentService $payments): JsonResponse
    {
        $secret = (string) config('services.raines.secret');
        abort_if($secret === '', 503, 'The Raines link is not set up.');
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Signature')), 401, 'Bad signature.');
        $business = Business::query()->where('ulid', (string) config('services.raines.business'))->first();
        abort_if($business === null, 503, 'The Raines link has no business to post to.');
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string', 'max:120']]);

        return response()->json(['unknown' => $payments->unknownIds($business, array_values(array_unique($data['ids'])))]);
    }
}
