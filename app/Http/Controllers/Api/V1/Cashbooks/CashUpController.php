<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Book;
use App\Models\Business;
use App\Models\CashUp;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\CashUpService;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;

/**
 * Anyone who can record entries in a book can cash it up. Someone who may not see the book's totals counts "blind":
 * they enter what is in the till and are not told what it should be.
 */
class CashUpController extends CashbookController
{
    private const AMOUNT = 'regex:/^\d{1,12}(\.\d{1,4})?$/';

    public function __construct(private readonly CashUpService $cashUps) {}

    public function index(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');
        $query = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'modes' => ['sometimes', 'nullable', 'string', 'max:2000'], // ids, comma separated
            'unmarked' => ['sometimes', 'in:0,1'],
        ]);

        return $this->present($request->user(), $business, $model, $query);
    }

    public function store(Request $request, Business $business, string $book): JsonResponse
    {
        $model = $this->book($request, $business, $book, 'entries.create');
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'counted' => ['required', 'string', self::AMOUNT],
            'opening' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'collected' => ['sometimes', 'nullable', 'string', self::AMOUNT],
            'collected_by' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'modes' => ['sometimes', 'array', 'max:100'],
            'modes.*' => ['string'],
            'unmarked' => ['sometimes', 'boolean'],
        ], ['*.regex' => 'Enter amounts as numbers, for example 25 or 25.50.']);

        $seesTotals = $this->seesTotals($request->user(), $business, $model);
        $usual = $this->cashUps->usualModes($business, $this->cashUps->previous($business, $model, $data['day']));

        // Someone counting blind cannot choose the opening cash or which payments are counted.
        if (! $seesTotals) {
            unset($data['opening'], $data['modes'], $data['unmarked']);
        }

        $modes = isset($data['modes']) ? $this->modeIds($business, $data['modes']) : $usual['modes'];
        $this->cashUps->save($business, $request->user(), $model, $data, $modes, (bool) ($data['unmarked'] ?? $usual['unmarked']));

        return $this->present($request->user(), $business, $model, ['date' => $data['day']], 201);
    }

    public function destroy(Request $request, Business $business, string $book, string $cashUp): Response
    {
        $model = $this->book($request, $business, $book);
        CashUp::query()->forBusiness($business)->where('book_id', $model->id)->where('ulid', $cashUp)->firstOrFail()->delete();

        return response()->noContent();
    }

    /** @param array<string, mixed> $query */
    private function present(User $user, Business $business, Book $book, array $query, int $status = 200): JsonResponse
    {
        $today = Date::now($business->timezone)->toDateString();
        $day = (string) ($query['date'] ?? $today);
        $seesTotals = $this->seesTotals($user, $business, $book);
        $previous = $this->cashUps->previous($business, $book, $day);
        $chosen = $this->cashUps->usualModes($business, $previous);
        $modes = PaymentMode::query()->forBusiness($business)->orderBy('sort')->orderBy('id')->get();

        if ($seesTotals && array_key_exists('modes', $query)) {
            $chosen['modes'] = $this->modeIds($business, array_filter(explode(',', (string) $query['modes'])));
        }

        if ($seesTotals && array_key_exists('unmarked', $query)) {
            $chosen['unmarked'] = $query['unmarked'] === '1';
        }

        $done = $this->cashUps->on($business, $book, $day);
        $preview = null;

        if ($seesTotals && $done === null) {
            $moved = $this->cashUps->moved($business, $book, $day, $chosen['modes'], $chosen['unmarked']);
            $opening = $previous?->closingMinor() ?? 0;
            $preview = [
                'opening' => $this->money($business, $book, $opening), 'cash_in' => $this->money($business, $book, $moved['in']),
                'cash_out' => $this->money($business, $book, $moved['out']), 'expected' => $this->money($business, $book, $opening + $moved['in'] - $moved['out']),
            ];
        }

        $history = CashUp::query()->forBusiness($business)->where('book_id', $book->id)->with('creator')->orderByDesc('day')->limit(30)->get();

        return response()->json(['data' => [
            'today' => $today,
            'date' => $day,
            'currency' => $book->currencyCode($business),
            'can_see_totals' => $seesTotals,
            'can_add' => app(BusinessAccess::class)->can($user, $business, 'operations.manage'),
            'can_remove' => app(BusinessAccess::class)->can($user, $business, 'reference.manage') && app(BusinessAccess::class)->can($user, $business, 'records.delete'),
            'modes' => $modes->filter(fn (PaymentMode $m): bool => $m->archived_at === null || in_array($m->id, $chosen['modes'], true))
                ->map(fn (PaymentMode $m): array => ['id' => $m->ulid, 'name' => $m->name, 'counted' => in_array($m->id, $chosen['modes'], true)])->values()->all(),
            'unmarked' => $chosen['unmarked'],
            'preview' => $preview,
            'done' => $done === null ? null : $this->record($business, $book, $done->load('creator'), $seesTotals),
            'history' => $history->map(fn (CashUp $c): array => $this->record($business, $book, $c, $seesTotals))->all(),
        ]], $status);
    }

    /** @return array<string, mixed> */
    private function record(Business $business, Book $book, CashUp $c, bool $seesTotals): array
    {
        $row = [
            'id' => $c->ulid,
            'date' => $c->day->toDateString(),
            'counted' => $this->money($business, $book, $c->counted_minor),
            'collected' => $this->money($business, $book, $c->collected_minor),
            'collected_by' => $c->collected_by,
            'closing' => $this->money($business, $book, $c->closingMinor()),
            'note' => $c->note,
            'by' => $c->creator?->name,
            'totals' => null,
        ];

        if ($seesTotals) {
            $now = $this->cashUps->moved($business, $book, $c->day->toDateString(), array_map(intval(...), $c->payment_mode_ids), $c->include_unmarked);
            $row['totals'] = [
                'opening' => $this->money($business, $book, $c->opening_minor),
                'cash_in' => $this->money($business, $book, $c->cash_in_minor),
                'cash_out' => $this->money($business, $book, $c->cash_out_minor),
                'expected' => $this->money($business, $book, $c->expectedMinor()),
                'difference' => $this->money($business, $book, $c->differenceMinor()),
                // Entries added, changed or removed for that day after the till was counted.
                'changed' => $now['in'] !== $c->cash_in_minor || $now['out'] !== $c->cash_out_minor,
            ];
        }

        return $row;
    }

    /**
     * @param  array<int, mixed>  $ulids
     * @return list<int>
     */
    private function modeIds(Business $business, array $ulids): array
    {
        return PaymentMode::query()->forBusiness($business)->whereIn('ulid', $ulids)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    private function seesTotals(User $user, Business $business, Book $book): bool
    {
        return app(BusinessAccess::class)->can($user, $business, 'totals.view', $book);
    }

    /** @return array<string, mixed> */
    private function money(Business $business, Book $book, int $minor): array
    {
        return Money::of($minor, $book->currencyCode($business))->toArray(); // a cash-up counts one cashbook, in its currency
    }
}
