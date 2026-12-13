<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\CashCollection;
use App\Services\Businesses\BusinessAccess;
use App\Services\Payments\CashCollectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cash handed out against a one-time code. People with `collections.request` file requests and see their own; people with
 * `collections.issue` see every request, check the code and hand the cash over. Both are checked here (a person may have
 * either), and the code itself is only ever shown in the answer to the call that made it.
 */
class CashCollectionsController extends Controller
{
    public function __construct(private readonly CashCollectionService $collections, private readonly BusinessAccess $access) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        [$requests, $issues] = $this->caps($request, $business);
        abort_unless($requests || $issues, 403);

        $q = CashCollection::query()->forBusiness($business)->with(['requester:id,name', 'issuer:id,name', 'book:id,name'])->orderByDesc('id');

        if (! $issues) {
            $q->where('requested_by', $request->user()->id); // requesters only ever see their own
        }

        if ($request->filled('status')) {
            $q->where('status', (string) $request->query('status'));
        }

        $rows = $q->limit(100)->get();

        return response()->json([
            'data' => $rows->map(fn (CashCollection $c): array => $this->present($c))->values(),
            'meta' => ['waiting' => $rows->filter(fn (CashCollection $c): bool => $c->isOpen())->count(), 'can_request' => $requests, 'can_issue' => $issues],
        ]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        [$requests] = $this->caps($request, $business);
        abort_unless($requests, 403);

        $data = $request->validate([
            'collector_name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'book_id' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $book = $this->book($request, $business, $data['book_id']);
        abort_unless($this->access->can($request->user(), $business, 'entries.create', $book), 403, 'You cannot add entries to that cashbook.');

        [$collection, $otp] = $this->collections->request($business, $request->user(), $book, $data, $request->ip());

        return response()->json([
            'data' => $this->present($collection->load(['requester:id,name', 'book:id,name'])),
            'otp' => $otp, // shown once: give it to the collector
            'otp_expires_at' => $collection->otp_expires_at->toIso8601String(),
        ], 201);
    }

    public function issue(Request $request, Business $business, string $collection): JsonResponse
    {
        [, $issues] = $this->caps($request, $business);
        abort_unless($issues, 403);
        $data = $request->validate(['otp' => ['required', 'string', 'max:12']]);
        $c = $this->find($business, $collection);
        abort_unless($this->access->canAccessBook($request->user(), $business, $c->book), 404);

        return response()->json(['data' => $this->present($this->collections->issue($business, $request->user(), $c, $data['otp'], $request->ip())->load(['requester:id,name', 'issuer:id,name', 'book:id,name']))]);
    }

    public function newCode(Request $request, Business $business, string $collection): JsonResponse
    {
        $c = $this->mine($request, $business, $collection);
        $otp = $this->collections->newCode($c, $business, $request->user(), $request->ip());

        return response()->json(['data' => $this->present($c->refresh()->load(['requester:id,name', 'book:id,name'])), 'otp' => $otp, 'otp_expires_at' => $c->otp_expires_at->toIso8601String()]);
    }

    public function cancel(Request $request, Business $business, string $collection): JsonResponse
    {
        $c = $this->mine($request, $business, $collection);

        return response()->json(['data' => $this->present($this->collections->cancel($business, $request->user(), $c, $request->ip())->load(['requester:id,name', 'book:id,name']))]);
    }

    /** A request the person may act on: their own, or any when they can issue. */
    private function mine(Request $request, Business $business, string $ulid): CashCollection
    {
        [$requests, $issues] = $this->caps($request, $business);
        abort_unless($requests || $issues, 403);
        $c = $this->find($business, $ulid);
        abort_unless($issues || $c->requested_by === $request->user()->id, 404);

        return $c;
    }

    private function find(Business $business, string $ulid): CashCollection
    {
        return CashCollection::query()->forBusiness($business)->where('ulid', $ulid)->with(['requester:id,name', 'book'])->firstOrFail();
    }

    private function book(Request $request, Business $business, string $ulid): Book
    {
        $book = Book::query()->forBusiness($business)->where('ulid', $ulid)->whereNull('archived_at')->first();
        abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);

        return $book;
    }

    /** @return array{0: bool, 1: bool} may request, may issue */
    private function caps(Request $request, Business $business): array
    {
        return [$this->access->can($request->user(), $business, 'collections.request'), $this->access->can($request->user(), $business, 'collections.issue')];
    }

    /** @return array<string, mixed> */
    private function present(CashCollection $c): array
    {
        $status = $c->status === 'pending' && $c->otp_expires_at->isPast() ? 'expired' : $c->status;

        return [
            'id' => $c->ulid, 'status' => $status, 'collector_name' => $c->collector_name, 'amount' => $c->amount, 'currency' => $c->currency, 'notes' => $c->notes,
            'book' => $c->relationLoaded('book') && $c->book ? ['id' => $c->book->ulid, 'name' => $c->book->name] : null,
            'requested_by' => $c->requester?->name, 'created_at' => $c->created_at?->toIso8601String(), 'otp_expires_at' => $c->otp_expires_at->toIso8601String(),
            'issued_by' => $c->relationLoaded('issuer') ? $c->issuer?->name : null, 'issued_at' => $c->issued_at?->toIso8601String(),
        ];
    }
}
