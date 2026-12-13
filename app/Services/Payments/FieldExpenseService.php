<?php

namespace App\Services\Payments;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\FieldExpense;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What drivers and delivery people spend in the field, and paying them back what came out of their own pocket. */
class FieldExpenseService
{
    public function __construct(private readonly EntryService $entries, private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data amount, description, paid_from, spent_at?, currency?, book_id (ulid; needed when paid from company money) */
    public function record(Business $business, User $user, ?Book $book, array $data, ?string $ip): FieldExpense
    {
        $currency = strtoupper((string) ($data['currency'] ?? $business->currency));
        $own = $data['paid_from'] === 'own_pocket';
        $spent = isset($data['spent_at']) ? \Illuminate\Support\Carbon::parse((string) $data['spent_at']) : now();

        if (! $own && $book === null) {
            throw ValidationException::withMessages(['book_id' => 'Choose the cashbook this company money came from.']);
        }

        return DB::transaction(function () use ($business, $user, $book, $data, $currency, $own, $spent, $ip): FieldExpense {
            $expense = FieldExpense::create([
                'business_id' => $business->id, 'user_id' => $user->id, 'book_id' => $book?->id,
                'amount' => round((float) $data['amount'], 2), 'currency' => $currency, 'description' => $data['description'],
                'paid_from' => $own ? 'own_pocket' : 'company', 'status' => $own ? 'owed' : 'recorded', 'spent_at' => $spent,
            ]);

            // Company money has already left: it goes into the cashbook now. Own money only becomes cash out when it is paid back.
            if (! $own) {
                $entry = $this->entries->create($business, $user, $book, $this->entryData($business, $currency, (string) $expense->amount, $spent->toDateTimeString(), 'Field expense · '.$user->name.' · '.$expense->description), $ip, 'field');
                $expense->update(['entry_id' => $entry->id]);
            }

            $this->audit->record('field_expense.recorded', $user, $business, ['expense' => $expense->ulid, 'paid_from' => $expense->paid_from, 'amount' => (string) $expense->amount, 'currency' => $currency], $ip);

            return $expense;
        });
    }

    /**
     * Pay a person back for everything they spent from their own pocket (one cash-out entry per currency).
     *
     * @return array{count: int, paid: array<string, string>}
     */
    public function reimburse(Business $business, User $actor, User $person, Book $book, ?string $ip): array
    {
        $owed = FieldExpense::query()->forBusiness($business)->where('user_id', $person->id)->where('status', 'owed')->orderBy('spent_at')->get();

        if ($owed->isEmpty()) {
            throw new BusinessRuleException('nothing_owed', "{$person->name} is not owed anything.");
        }

        return DB::transaction(function () use ($business, $actor, $person, $book, $owed, $ip): array {
            $paid = [];

            foreach ($owed->groupBy('currency') as $currency => $rows) {
                $total = round((float) $rows->sum('amount'), 2);
                $list = $rows->map(fn (FieldExpense $e): string => $e->spent_at->format('d M').' '.$e->description.' ('.number_format((float) $e->amount, 2).')')->implode('; ');
                $entry = $this->entries->create($business, $actor, $book, $this->entryData($business, (string) $currency, (string) $total, now()->toDateTimeString(), 'Paid back to '.$person->name.' for their own money spent: '.$list), $ip, 'field');

                FieldExpense::query()->whereIn('id', $rows->pluck('id'))->update(['status' => 'reimbursed', 'reimbursed_by' => $actor->id, 'reimbursed_at' => now(), 'entry_id' => $entry->id, 'book_id' => $book->id]);
                $paid[(string) $currency] = number_format($total, 2, '.', '');
            }

            $this->audit->record('field_expense.reimbursed', $actor, $business, ['person' => $person->id, 'paid' => $paid], $ip);

            return ['count' => $owed->count(), 'paid' => $paid];
        });
    }

    /** @return array<string, mixed> */
    private function entryData(Business $business, string $currency, string $amount, string $at, string $remarks): array
    {
        $account = MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('currency', $currency)->orderByDesc('is_default')->orderBy('id')->first()
            ?? throw new BusinessRuleException('no_account_for_currency', "You have no money account in {$currency}.");

        return ['type' => 'out', 'amount' => $amount, 'entry_at' => $at, 'account_id' => $account->ulid, 'remarks' => $remarks];
    }
}
