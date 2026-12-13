<?php

namespace App\Http\Controllers\Api\V1\Admin\Cashbooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Cashbooks\ListEntriesRequest;
use App\Http\Requests\Api\V1\Cashbooks\UpdateEntryRequest;
use App\Http\Resources\Api\V1\Cashbooks\BookResource;
use App\Http\Resources\Api\V1\Cashbooks\EntryResource;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Services\AuditLogService;
use App\Services\Cashbooks\BookService;
use App\Services\Cashbooks\EntryFilter;
use App\Services\Cashbooks\EntryQuery;
use App\Services\Cashbooks\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Back office: staff see every business's cashbooks and may amend them.
 * Reading needs `cashbooks.admin.view`; changing needs `cashbooks.admin.manage`. Every change is
 * made through the same services the customer screens use (so entry history, totals and locked
 * periods behave the same) and is written to the audit log under the staff member's name.
 */
class AdminCashbooksController extends Controller
{
    private const WITH = ['account', 'contact', 'category', 'paymentMode', 'taxCode', 'tags', 'creator'];

    public function __construct(
        private readonly BookService $books,
        private readonly EntryService $entries,
        private readonly EntryQuery $query,
        private readonly AuditLogService $audit,
    ) {}

    public function businesses(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:5,100']]);
        $term = isset($data['search']) ? '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($data['search'])).'%' : null;

        $page = Business::query()->with('owner:id,name,email')
            ->withCount(['books as books_count' => fn ($q) => $q->whereNull('archived_at')])
            ->when($term, fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw("lower(name) like ? escape '\\'", [$term])
                ->orWhereHas('owner', fn ($o) => $o->whereRaw("lower(email) like ? escape '\\'", [$term])->orWhereRaw("lower(name) like ? escape '\\'", [$term]))))
            ->orderBy('name')->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Business $b): array => $this->presentBusiness($b))->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()],
        ]);
    }

    public function show(string $workspace): JsonResponse
    {
        $model = $this->business($workspace);
        $books = Book::query()->forBusiness($model)->orderByRaw('archived_at is not null')->orderBy('name')->orderBy('id')->get();

        return response()->json(['data' => $this->presentBusiness($model->loadMissing('owner:id,name,email')) + [
            'books' => $books->map(fn (Book $b) => (new BookResource($b))->withTotals(true, $model->currency)->resolve())->values(),
        ]]);
    }

    public function entries(ListEntriesRequest $request, string $workspace, string $book): AnonymousResourceCollection
    {
        $model = $this->business($workspace);
        $bookModel = $this->book($model, $book);
        $filter = EntryFilter::fromArray($request->validated(), $model);

        $page = $this->query->ordered($this->query->for($model, $bookModel, $filter)->with(self::WITH)->withCount('files'), $filter)
            ->cursorPaginate((int) $request->input('limit', 50));

        return EntryResource::collection($page);
    }

    public function updateBook(Request $request, string $workspace, string $book): JsonResponse
    {
        $model = $this->business($workspace);
        $bookModel = $this->book($model, $book);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'archived' => ['sometimes', 'boolean'],
            'locked_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $before = $bookModel->only(['name', 'description', 'currency', 'archived_at', 'locked_until']);

        if (array_intersect(['name', 'description', 'currency'], array_keys($data)) !== []) {
            $this->books->update($model, $bookModel, $data['name'] ?? null, $data['description'] ?? null, array_key_exists('description', $data), $data['currency'] ?? null);
        }

        if (array_key_exists('archived', $data)) {
            $this->books->archive($bookModel->refresh(), (bool) $data['archived']);
        }

        if (array_key_exists('locked_until', $data)) {
            $bookModel->refresh()->forceFill(['locked_until' => $data['locked_until']])->save();
        }

        $this->audit->record('admin.cashbook.book.updated', $request->user(), $bookModel, ['business' => $model->ulid, 'before' => $before, 'changes' => $data], $request->ip());

        return response()->json(['data' => (new BookResource($bookModel->refresh()))->withTotals(true, $model->currency)->resolve()]);
    }

    public function updateEntry(UpdateEntryRequest $request, string $workspace, string $book, string $entry): EntryResource
    {
        $model = $this->business($workspace);
        $bookModel = $this->book($model, $book);
        $row = $this->entry($model, $bookModel, $entry);

        $data = $request->validated();
        $version = (int) $data['version'];
        unset($data['version']);

        $updated = $this->entries->update($model, $request->user(), $row, $data, $version, $request->ip());
        $this->audit->record('admin.cashbook.entry.updated', $request->user(), $updated, ['business' => $model->ulid, 'book' => $bookModel->ulid, 'fields' => array_keys($data)], $request->ip());

        return new EntryResource($updated->load(self::WITH)->setRelation('book', $bookModel));
    }

    public function destroyEntry(Request $request, string $workspace, string $book, string $entry): Response
    {
        $model = $this->business($workspace);
        $bookModel = $this->book($model, $book);
        $row = $this->entry($model, $bookModel, $entry);

        $this->entries->delete($model, $request->user(), $row, $request->ip());
        $this->audit->record('admin.cashbook.entry.deleted', $request->user(), $row, ['business' => $model->ulid, 'book' => $bookModel->ulid], $request->ip());

        return response()->noContent();
    }

    private function business(string $ulid): Business
    {
        return Business::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function book(Business $business, string $ulid): Book
    {
        return Book::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function entry(Business $business, Book $book, string $ulid): Entry
    {
        return Entry::query()->forBusiness($business)->where('book_id', $book->id)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function presentBusiness(Business $b): array
    {
        return [
            'id' => $b->ulid,
            'name' => $b->name,
            'currency' => $b->currency,
            'country' => $b->country,
            'owner' => $b->owner ? ['name' => $b->owner->name, 'email' => $b->owner->email] : null,
            'books_count' => $b->books_count ?? Book::query()->forBusiness($b)->whereNull('archived_at')->count(),
            'members_count' => $b->memberCount(),
            'created_at' => $b->created_at,
        ];
    }
}
