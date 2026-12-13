<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Requests\Api\V1\Cashbooks\BulkEntriesRequest;
use App\Http\Requests\Api\V1\Cashbooks\ListEntriesRequest;
use App\Http\Requests\Api\V1\Cashbooks\StoreEntryBatchRequest;
use App\Http\Requests\Api\V1\Cashbooks\StoreEntryRequest;
use App\Http\Requests\Api\V1\Cashbooks\UpdateEntryRequest;
use App\Http\Resources\Api\V1\Cashbooks\EntryResource;
use App\Http\Resources\Api\V1\Cashbooks\EntryRevisionResource;
use App\Models\Business;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\EntryBulkService;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Cashbooks\EntryQuery;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\LedgerSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** The ledger. Authorization: book access (404), capability (403), and for edits the own-entry/24 h rule (403). */
class EntriesController extends CashbookController
{
    private const WITH = ['account', 'contact', 'category', 'paymentMode', 'taxCode', 'tags', 'creator'];

    public function __construct(
        private readonly EntryService $entries,
        private readonly EntryQuery $query,
        private readonly BusinessAccess $access,
    ) {}

    public function index(ListEntriesRequest $request, Business $business, string $book): AnonymousResourceCollection
    {
        $model = $this->book($request, $business, $book);
        $filter = EntryFilter::fromArray($request->validated(), $business);

        $page = $this->query->ordered($this->query->for($business, $model, $filter)->with(self::WITH)->withCount('files'), $filter)
            ->cursorPaginate((int) $request->input('limit', 50));

        return EntryResource::collection($page);
    }

    public function summary(ListEntriesRequest $request, Business $business, string $book, LedgerSummaryService $summary): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'totals.view');

        return response()->json(['data' => $summary->forBook($business, $model, EntryFilter::fromArray($request->validated(), $business))]);
    }

    public function store(StoreEntryRequest $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');

        $entry = $this->entries->create($business, $request->user(), $model, $request->validated(), $this->ip($request));

        return (new EntryResource($entry->load(self::WITH)->setRelation('book', $model)))->response()->setStatusCode(201);
    }

    /** Saves every row or none. The rows share the type, date, contact, category and payment mode. */
    public function storeBatch(StoreEntryBatchRequest $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');
        $shared = $request->validated();
        $rows = array_values($shared['rows']);
        unset($shared['rows']);

        $created = DB::transaction(function () use ($request, $business, $model, $shared, $rows): int {
            // A time without an offset is on the business's clock, as it is for a single entry.
            $at = Date::parse($shared['entry_at'] ?? 'now', $business->timezone);

            foreach ($rows as $i => $row) {
                $entry = $this->entries->create($business, $request->user(), $model, [
                    'amount' => $row['amount'],
                    'remarks' => $row['remarks'] ?? null,
                    // A second apart, so the ledger keeps the order the lines were typed in.
                    'entry_at' => $at->copy()->addSeconds($i)->toIso8601String(),
                ] + $shared, $this->ip($request));

                // A new contact is made by the first row and reused by the rest.
                if (isset($shared['contact']) && $entry->contact !== null) {
                    $shared['contact_id'] = $entry->contact->ulid;
                    unset($shared['contact']);
                }
            }

            return count($rows);
        });

        return response()->json(['data' => ['created' => $created]], 201);
    }

    public function show(Request $request, Business $business, string $book, string $entry): EntryResource
    {
        $model = $this->book($request, $business, $book);

        return new EntryResource($this->find($business, $model->id, $entry)->load(self::WITH)->setRelation('book', $model));
    }

    public function update(UpdateEntryRequest $request, Business $business, string $book, string $entry): EntryResource
    {
        $model = $this->book($request, $business, $book);
        $row = $this->find($business, $model->id, $entry);
        $this->authorizeChange($request, $business, $row, 'update');

        $data = $request->validated();
        $version = (int) $data['version'];
        unset($data['version']);

        $updated = $this->entries->update($business, $request->user(), $row, $data, $version, $this->ip($request));

        return new EntryResource($updated->load(self::WITH)->setRelation('book', $model));
    }

    public function destroy(Request $request, Business $business, string $book, string $entry): Response
    {
        $model = $this->book($request, $business, $book);
        $row = $this->find($business, $model->id, $entry);
        $this->authorizeChange($request, $business, $row, 'delete');

        $this->entries->delete($business, $request->user(), $row, $this->ip($request));

        return response()->noContent();
    }

    public function restore(Request $request, Business $business, string $book, string $entry): EntryResource
    {
        $model = $this->book($request, $business, $book);
        $row = $this->find($business, $model->id, $entry, withTrashed: true);
        $this->authorizeChange($request, $business, $row, 'delete');

        $restored = $this->entries->restore($business, $request->user(), $row, $this->ip($request));

        return new EntryResource($restored->load(self::WITH)->setRelation('book', $model));
    }

    public function revisions(Request $request, Business $business, string $book, string $entry): AnonymousResourceCollection
    {
        $model = $this->book($request, $business, $book);
        $row = $this->find($business, $model->id, $entry, withTrashed: true);

        return EntryRevisionResource::collection(
            EntryRevision::query()->where('business_id', $business->id)->where('entry_id', $row->id)->orderBy('id')->get()
        );
    }

    public function bulk(BulkEntriesRequest $request, Business $business, string $book, EntryBulkService $bulk): JsonResponse
    {
        $this->book($request, $business, $book, 'entries.create');
        $data = $request->validated();

        return response()->json(['data' => $bulk->run($business, $request->user(), $data['action'], $data['ids'], $data, $this->ip($request))]);
    }

    private function find(Business $business, int $bookId, string $ulid, bool $withTrashed = false): Entry
    {
        return Entry::query()->forBusiness($business)->when($withTrashed, fn ($q) => $q->withTrashed())
            ->where('book_id', $bookId)->where('ulid', $ulid)->firstOrFail();
    }

    private function authorizeChange(Request $request, Business $business, Entry $entry, string $verb): void
    {
        abort_unless($this->access->canModifyEntry($request->user(), $business, $entry, $verb), 403, 'You cannot change this entry.');
    }
}
