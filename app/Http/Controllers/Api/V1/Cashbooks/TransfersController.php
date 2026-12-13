<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Resources\Api\V1\Cashbooks\TransferResource;
use App\Models\Business;
use App\Models\Transfer;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Moves between two of the business's own accounts (both legs written together). */
class TransfersController extends CashbookController
{
    public function __construct(private readonly TransferService $transfers) {}

    public function index(Request $request, Business $business): AnonymousResourceCollection
    {
        return TransferResource::collection(
            Transfer::query()->forBusiness($business)
                ->when(($visible = app(BusinessAccess::class)->visibleBookIds($request->user(), $business)) !== null, fn ($q) => $q->whereIn('book_id', $visible ?? []))
                ->orderByDesc('occurred_at')->orderByDesc('id')->cursorPaginate(50)
        );
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate($this->rules() + ['book_id' => ['required', 'string', 'max:40']]);
        $book = $this->book($request, $business, $data['book_id'], 'entries.create');

        $transfer = $this->transfers->create($business, $request->user(), $book, $data, $this->ip($request));

        return (new TransferResource($transfer->refresh()))->response()->setStatusCode(201);
    }

    /** Replaces the transfer's details; both legs are rewritten. */
    public function update(Request $request, Business $business, string $transfer): TransferResource
    {
        $model = $this->find($business, $transfer);

        return new TransferResource($this->transfers->update($business, $request->user(), $model, $request->validate($this->rules()), $this->ip($request)));
    }

    public function destroy(Request $request, Business $business, string $transfer): Response
    {
        $this->transfers->delete($business, $request->user(), $this->find($business, $transfer), $this->ip($request));

        return response()->noContent();
    }

    private function find(Business $business, string $ulid): Transfer
    {
        return Transfer::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'from_account_id' => ['required', 'string', 'max:40'],
            'to_account_id' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'string', 'max:120'],
            'amount_to' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fx_rate' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'fee' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fee_category_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
