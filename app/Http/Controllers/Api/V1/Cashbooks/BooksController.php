<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Resources\Api\V1\Cashbooks\BookResource;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\Category;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\BookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Books (purpose groupings of entries). Resource-style: the actions are small and share one lookup. */
class BooksController extends CashbookController
{
    public function __construct(private readonly BookService $books, private readonly BusinessAccess $access) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'archived' => ['sometimes', 'boolean']]);

        $visible = $this->access->visibleBookIds($request->user(), $business);
        $books = Book::query()->forBusiness($business)
            ->when($visible !== null, fn ($q) => $q->whereIn('id', $visible))
            ->when($request->boolean('archived'), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when($request->filled('search'), fn ($q) => $q->whereRaw("lower(name) like ? escape '\\'", ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower((string) $request->string('search'))).'%']))
            ->orderByDesc('updated_at')->orderByDesc('id')->get();

        return response()->json(['data' => $books->map(fn (Book $book) => $this->present($request, $business, $book)->resolve($request))->values()]);
    }

    public function suggestions(): JsonResponse
    {
        return response()->json(['data' => BookService::SUGGESTIONS]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:500'], 'currency' => ['sometimes', 'nullable', 'string', 'size:3']]);

        $book = $this->books->create($business, $request->user(), $data['name'], $data['description'] ?? null, $data['currency'] ?? null);

        return $this->present($request, $business, $book)->response()->setStatusCode(201);
    }

    public function show(Request $request, Business $business, string $book): BookResource
    {
        return $this->present($request, $business, $this->book($request, $business, $book));
    }

    public function update(Request $request, Business $business, string $book): BookResource
    {
        $model = $this->book($request, $business, $book);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'], 'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'currency' => ['sometimes', 'string', 'size:3'],
            // Pre-filled on new entries in this cashbook (Cashbook settings).
            'default_category_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'default_payment_mode_id' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        $settings = null;

        foreach (['default_category_id' => Category::class, 'default_payment_mode_id' => PaymentMode::class] as $key => $model_class) {
            if ($request->has($key)) {
                $ulid = $data[$key] ?? null;
                abort_if($ulid !== null && ! $model_class::query()->where('business_id', $business->id)->where('ulid', $ulid)->exists(), 422, 'Choose a valid option.');
                $settings[$key] = $ulid;
            }
        }

        $this->books->update($business, $model, $data['name'] ?? null, $data['description'] ?? null, $request->has('description'), $data['currency'] ?? null, $settings);

        return $this->present($request, $business, $model->refresh());
    }

    public function destroy(Request $request, Business $business, string $book): Response
    {
        $this->books->delete($this->book($request, $business, $book));

        return response()->noContent();
    }

    public function duplicate(Request $request, Business $business, string $book): JsonResponse
    {
        $source = $this->book($request, $business, $book);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'with_entries' => ['sometimes', 'boolean']]);

        $copy = $this->books->duplicate($business, $request->user(), $source, $data['name'], $request->boolean('with_entries'), $this->ip($request));

        return $this->present($request, $business, $copy->refresh())->response()->setStatusCode(201);
    }

    public function archive(Request $request, Business $business, string $book): BookResource
    {
        return $this->present($request, $business, $this->books->archive($this->book($request, $business, $book), true));
    }

    public function unarchive(Request $request, Business $business, string $book): BookResource
    {
        return $this->present($request, $business, $this->books->archive($this->book($request, $business, $book), false));
    }

    /** Close (or reopen) the book up to a date: no entry dated on or before it can then be added, changed, moved or deleted. */
    public function lock(Request $request, Business $business, string $book): BookResource
    {
        $data = $request->validate(['locked_until' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);
        $model = $this->book($request, $business, $book);
        $model->locked_until = $data['locked_until'];
        $model->save();
        app(AuditLogService::class)->record('book.period_locked', $request->user(), $business, ['book' => $model->ulid, 'locked_until' => $data['locked_until']], $request->ip());

        return $this->present($request, $business, $model);
    }

    public function members(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book);
        $rows = BookMember::query()->where('book_id', $model->id)->get();
        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return response()->json(['data' => $rows->map(fn (BookMember $m) => [
            'user_id' => $users[$m->user_id]->ulid ?? null,
            'name' => $users[$m->user_id]->name ?? null,
            'role' => $m->role,
            'can_view_totals' => $m->can_view_totals,
        ])->values()]);
    }

    public function setMembers(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book);
        $data = $request->validate([
            'members' => ['present', 'array', 'max:200'],
            'members.*.user_id' => ['required', 'string', 'max:40'],
            'members.*.role' => ['required', Rule::in(['admin', 'data_operator', 'viewer'])],
            'members.*.can_view_totals' => ['sometimes', 'boolean'],
        ]);

        $this->books->setMembers($business, $model, $data['members']);

        return $this->members($request, $business, $book);
    }

    private function present(Request $request, Business $business, Book $book): BookResource
    {
        $show = $this->access->can($request->user(), $business, 'totals.view', $book);

        return (new BookResource($book))->withTotals($show, $business->currency);
    }
}
