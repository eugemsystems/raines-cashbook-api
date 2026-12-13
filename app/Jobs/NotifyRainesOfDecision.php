<?php

namespace App\Jobs;

use App\Models\IncomingPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Tells the Raines shop what the accountant decided about a payment, so staff can see "posted" or "rejected, why" on the order. */
class NotifyRainesOfDecision implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 5;

    public function __construct(public int $paymentId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(): void
    {
        $url = (string) config('services.raines.callback_url');
        $secret = (string) config('services.raines.secret');
        $p = IncomingPayment::query()->find($this->paymentId);

        if ($url === '' || $secret === '' || $p === null || ! in_array($p->status, ['approved', 'rejected'], true)) {
            return;
        }

        $decider = $p->decided_by ? \App\Models\User::query()->whereKey($p->decided_by)->value('name') : null;
        $book = $p->book_id ? \App\Models\Book::query()->whereKey($p->book_id)->value('name') : null;
        $raw = json_encode([
            'id' => $p->external_id, 'status' => $p->status, 'note' => $p->review_note, 'decided_by' => $decider, 'decided_at' => $p->decided_at?->toIso8601String(),
            'book' => $book, 'flagged' => $p->flag_reason !== null,
        ], JSON_UNESCAPED_SLASHES);

        $resp = Http::timeout(10)->acceptJson()->withBody($raw, 'application/json')
            ->withHeaders(['X-Signature' => 'sha256='.hash_hmac('sha256', $raw, $secret)])->post($url);

        if ($resp->failed()) {
            Log::warning('[Raines] decision not accepted', ['payment' => $p->ulid, 'status' => $resp->status()]);
            $resp->throw();
        }
    }
}
