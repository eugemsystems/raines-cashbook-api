<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\FieldExpense;
use App\Models\User;
use App\Services\Businesses\BusinessAccess;
use App\Services\Payments\FieldExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Field staff record what they spent (`expenses.field`); accountants see who is owed and pay them back (`expenses.reimburse`).
 * The capabilities are checked in the routes; what a person can see is always limited to their own unless they can reimburse.
 */
class FieldExpensesController extends Controller
{
    public function __construct(private readonly FieldExpenseService $expenses, private readonly BusinessAccess $access) {}

    /** My own expenses, newest first, and what I am still owed. */
    public function mine(Request $request, Business $business): JsonResponse
    {
        $rows = FieldExpense::query()->forBusiness($business)->where('user_id', $request->user()->id)->orderByDesc('spent_at')->limit(100)->get();
        $owed = $rows->where('status', 'owed')->groupBy('currency')->map(fn ($g): string => number_format((float) $g->sum('amount'), 2, '.', ''));

        return response()->json(['data' => $rows->map(fn (FieldExpense $e): array => $this->present($e))->values(), 'meta' => ['owed' => $owed]]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'description' => ['required', 'string', 'max:300'],
            'paid_from' => ['required', 'in:own_pocket,company'],
            'spent_at' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'book_id' => ['nullable', 'string', 'max:40'],
        ]);

        $book = null;

        if (! empty($data['book_id'])) {
            $book = Book::query()->forBusiness($business)->where('ulid', $data['book_id'])->whereNull('archived_at')->first();
            abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);
            abort_unless($this->access->can($request->user(), $business, 'entries.create', $book), 403, 'You cannot add entries to that cashbook.');
        }

        return response()->json(['data' => $this->present($this->expenses->record($business, $request->user(), $book, $data, $request->ip()))], 201);
    }

    /** Everyone who is owed money, with the total and the items. */
    public function owed(Request $request, Business $business): JsonResponse
    {
        $rows = FieldExpense::query()->forBusiness($business)->where('status', 'owed')->with('user:id,name,ulid')->orderBy('spent_at')->get();

        $people = $rows->groupBy('user_id')->map(fn ($g): array => [
            'id' => $g->first()->user->ulid, 'name' => $g->first()->user->name,
            'owed' => $g->groupBy('currency')->map(fn ($c): string => number_format((float) $c->sum('amount'), 2, '.', '')),
            'items' => $g->map(fn (FieldExpense $e): array => $this->present($e))->values(),
        ])->values();

        return response()->json(['data' => $people]);
    }

    public function reimburse(Request $request, Business $business, string $person): JsonResponse
    {
        $data = $request->validate(['book_id' => ['required', 'string', 'max:40']]);
        $user = User::query()->where('ulid', $person)->firstOrFail();
        abort_unless(BusinessMember::query()->where('business_id', $business->id)->where('user_id', $user->id)->exists(), 404);
        $book = Book::query()->forBusiness($business)->where('ulid', $data['book_id'])->whereNull('archived_at')->first();
        abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);

        return response()->json(['data' => $this->expenses->reimburse($business, $request->user(), $user, $book, $request->ip())]);
    }

    /** @return array<string, mixed> */
    private function present(FieldExpense $e): array
    {
        return ['id' => $e->ulid, 'amount' => $e->amount, 'currency' => $e->currency, 'description' => $e->description, 'paid_from' => $e->paid_from, 'status' => $e->status, 'spent_at' => $e->spent_at->toIso8601String(), 'reimbursed_at' => $e->reimbursed_at?->toIso8601String()];
    }
}
