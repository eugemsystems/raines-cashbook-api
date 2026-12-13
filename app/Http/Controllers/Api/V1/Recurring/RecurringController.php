<?php

namespace App\Http\Controllers\Api\V1\Recurring;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Services\Businesses\BusinessAccess;
use App\Services\Recurring\RecurringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Recurring entries and transfers: the member needs to be able to add entries (or make transfers) in the rule's book. */
class RecurringController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly RecurringService $recurring) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $ids = $this->access->visibleBookIds($request->user(), $business);
        $q = RecurringRule::query()->forBusiness($business)->orderBy('next_run_on')->orderBy('id');
        $ids === null || $q->whereIn('book_id', $ids);

        return response()->json(['data' => $q->get()->map(fn (RecurringRule $r): array => $this->present($r))]);
    }

    public function show(Request $request, Business $business, string $rule): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($request, $business, $rule))]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $this->validated($request);
        $book = Book::query()->forBusiness($business)->where('ulid', (string) $data['book_id'])->first();
        abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);
        $this->authorise($request, $business, $book, (string) $data['kind']);

        return response()->json(['data' => $this->present($this->recurring->create($business, $request->user(), $book, $data, $request->ip()))], 201);
    }

    public function update(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);
        $data = $this->validated($request, true);

        return response()->json(['data' => $this->present($this->recurring->update($business, $request->user(), $model, $data, $request->ip()))]);
    }

    public function destroy(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);
        $model->delete(); // entries already posted stay; occurrences go with the rule

        return response()->json(['message' => 'Recurring rule deleted.']);
    }

    public function pause(Request $request, Business $business, string $rule): JsonResponse
    {
        return $this->toggle($request, $business, $rule, true);
    }

    public function resume(Request $request, Business $business, string $rule): JsonResponse
    {
        return $this->toggle($request, $business, $rule, false);
    }

    public function runNow(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);
        $occurrence = $this->recurring->runNow($model, $business, $request->user());

        return response()->json(['data' => $this->occurrence($occurrence)], 201);
    }

    public function occurrences(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $rows = RecurringOccurrence::query()->where('rule_id', $model->id)->orderByDesc('occurrence_date')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (RecurringOccurrence $o): array => $this->occurrence($o))]);
    }

    public function approve(Request $request, Business $business, string $rule, int $occurrence): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);
        $row = RecurringOccurrence::query()->where('rule_id', $model->id)->findOrFail($occurrence);

        return response()->json(['data' => $this->occurrence($this->recurring->approve($business, $request->user(), $model, $row))]);
    }

    public function skip(Request $request, Business $business, string $rule, int $occurrence): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);
        $row = RecurringOccurrence::query()->where('rule_id', $model->id)->findOrFail($occurrence);

        return response()->json(['data' => $this->occurrence($this->recurring->skip($row))]);
    }

    public function upcoming(Request $request, Business $business): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:366']])['days'] ?? 30);
        $visible = $this->access->visibleBookIds($request->user(), $business);
        $mine = $visible === null ? null : RecurringRule::query()->forBusiness($business)->whereIn('book_id', $visible)->pluck('ulid')->all();
        $rows = array_values(array_filter($this->recurring->upcoming($business, $days), fn (array $r): bool => $mine === null || in_array($r['rule'], $mine, true)));

        return response()->json(['data' => $rows]);
    }

    private function toggle(Request $request, Business $business, string $rule, bool $paused): JsonResponse
    {
        $model = $this->find($request, $business, $rule);
        $this->authorise($request, $business, $this->book($business, $model), $model->kind);

        return response()->json(['data' => $this->present($this->recurring->pause($model, $paused))]);
    }

    private function find(Request $request, Business $business, string $ulid): RecurringRule
    {
        $rule = RecurringRule::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
        $book = $this->book($business, $rule);
        abort_unless($this->access->canAccessBook($request->user(), $business, $book), 404);

        return $rule;
    }

    private function book(Business $business, RecurringRule $rule): Book
    {
        return Book::query()->forBusiness($business)->findOrFail($rule->book_id);
    }

    private function authorise(Request $request, Business $business, Book $book, string $kind): void
    {
        $cap = $kind === 'transfer' ? 'transfers.create' : 'entries.create';
        abort_unless($this->access->can($request->user(), $business, $cap, $book) && $this->access->can($request->user(), $business, 'entries.update.any', $book), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $kind = (string) $request->input('kind', 'entry');
        $data = $request->validate([
            'book_id' => $partial ? ['prohibited'] : ['required', 'string', 'max:40'],
            'kind' => $partial ? ['prohibited'] : ['sometimes', Rule::in(['entry', 'transfer'])],
            'name' => [$req, 'string', 'max:120'],
            'template' => [$req, 'array'],
            'template.amount' => [$partial || $request->filled('template.sweep_above') ? 'sometimes' : 'required', 'nullable', 'string', 'max:40'],
            'template.sweep_above' => ['sometimes', 'nullable', 'string', 'max:40'],
            'template.type' => [$kind === 'entry' && ! $partial ? 'required' : 'sometimes', Rule::in(['in', 'out'])],
            'template.from_account_id' => ['required_if:kind,transfer', 'string', 'max:40'],
            'template.to_account_id' => ['required_if:kind,transfer', 'string', 'max:40'],
            'template.*' => ['nullable'],
            'frequency' => [$req, Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'interval' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'by_weekday' => ['sometimes', 'nullable', 'integer', 'between:1,7'],
            'by_monthday' => ['sometimes', 'nullable', 'integer', 'between:1,31'],
            'starts_on' => [$req, 'date_format:Y-m-d', 'after_or_equal:'.now()->subYears(10)->toDateString()],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'max_occurrences' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5000'],
            'auto_post' => ['sometimes', 'boolean'],
            'catch_up' => ['sometimes', Rule::in(['skip', 'post_all', 'post_latest'])],
        ]);

        $partial || $data['kind'] ??= 'entry';

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(RecurringRule $r): array
    {
        return [
            'id' => $r->ulid, 'name' => $r->name, 'kind' => $r->kind, 'book_id' => Book::query()->whereKey($r->book_id)->value('ulid'),
            'template' => $r->template, 'frequency' => $r->frequency, 'interval' => $r->interval, 'by_weekday' => $r->by_weekday, 'by_monthday' => $r->by_monthday,
            'starts_on' => $r->starts_on->toDateString(), 'ends_on' => $r->ends_on?->toDateString(), 'max_occurrences' => $r->max_occurrences,
            'occurrences_count' => $r->occurrences_count, 'next_run_on' => $r->next_run_on?->toDateString(), 'status' => $r->status,
            'auto_post' => $r->auto_post, 'catch_up' => $r->catch_up, 'last_run_at' => $r->last_run_at,
        ];
    }

    /** @return array<string, mixed> */
    private function occurrence(RecurringOccurrence $o): array
    {
        return ['id' => $o->id, 'date' => $o->occurrence_date->toDateString(), 'status' => $o->status, 'entry_id' => $o->entry_id === null ? null : Entry::query()->whereKey($o->entry_id)->value('ulid'), 'error' => $o->error];
    }
}
