<?php

namespace App\Services\Cashbooks;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\CashUp;
use App\Models\Entry;
use App\Models\PaymentMode;
use App\Models\User;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** End-of-day cash-up: expected cash against counted cash, per cashbook and day. */
class CashUpService
{
    /**
     * Cash that went in and out on one day of the business's own clock.
     *
     * @param  list<int>  $modeIds
     * @return array{in: int, out: int}
     */
    public function moved(Business $business, Book $book, string $day, array $modeIds, bool $unmarked): array
    {
        $start = Date::parse($day, $business->timezone)->startOfDay();
        $query = Entry::query()->forBusiness($business)->where('book_id', $book->id)
            ->where('entry_at', '>=', $start->utc())
            ->where('entry_at', '<', Date::parse($day, $business->timezone)->startOfDay()->addDay()->utc())
            ->where(function ($q) use ($modeIds, $unmarked): void {
                $q->whereIn('payment_mode_id', $modeIds);
                $unmarked && $q->orWhereNull('payment_mode_id');
            });
        $sum = fn (string $type): int => (int) (clone $query)->where('type', EntryType::fromKey($type)->value)->sum('amount_minor'); // the cashbook's own currency

        return ['in' => $sum('in'), 'out' => $sum('out')];
    }

    /** The count before this day: its closing cash opens the day, and its choice of payment modes is reused. */
    public function previous(Business $business, Book $book, string $day): ?CashUp
    {
        return CashUp::query()->forBusiness($business)->where('book_id', $book->id)->whereDate('day', '<', $day)->orderByDesc('day')->first();
    }

    public function on(Business $business, Book $book, string $day): ?CashUp
    {
        return CashUp::query()->forBusiness($business)->where('book_id', $book->id)->whereDate('day', $day)->first();
    }

    /** @return array{modes: list<int>, unmarked: bool} */
    public function usualModes(Business $business, ?CashUp $previous): array
    {
        if ($previous !== null) {
            return ['modes' => array_map(intval(...), $previous->payment_mode_ids), 'unmarked' => $previous->include_unmarked];
        }

        $cash = PaymentMode::query()->forBusiness($business)->whereRaw('lower(name) = ?', ['cash'])->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        return ['modes' => $cash, 'unmarked' => true];
    }

    /**
     * @param  array{day: string, counted: string, opening?: string|null, collected?: string|null, collected_by?: string|null, note?: string|null}  $data
     * @param  list<int>  $modeIds
     */
    public function save(Business $business, User $actor, Book $book, array $data, array $modeIds, bool $unmarked): CashUp
    {
        $day = $data['day'];

        if ($day > Date::now($business->timezone)->toDateString()) {
            throw ValidationException::withMessages(['day' => 'That day has not happened yet.']);
        }

        $counted = $this->amount($book->currencyCode($business), 'counted', $data['counted']);
        $collected = $this->amount($book->currencyCode($business), 'collected', ($data['collected'] ?? null) ?: '0');

        if ($collected > $counted) {
            throw ValidationException::withMessages(['collected' => 'More cannot be taken out than was counted.']);
        }

        return DB::transaction(function () use ($business, $actor, $book, $data, $day, $counted, $collected, $modeIds, $unmarked): CashUp {
            Book::query()->forBusiness($business)->whereKey($book->id)->lockForUpdate()->first();

            if ($this->on($business, $book, $day) !== null) {
                throw new BusinessRuleException('cash_up_exists', 'This day has already been cashed up. Remove that cash-up to do it again.');
            }

            $opening = isset($data['opening']) && $data['opening'] !== ''
                ? $this->amount($book->currencyCode($business), 'opening', $data['opening'])
                : ($this->previous($business, $book, $day)?->closingMinor() ?? 0);
            $moved = $this->moved($business, $book, $day, $modeIds, $unmarked);

            return CashUp::create([
                'business_id' => $business->id, 'book_id' => $book->id, 'day' => $day, 'currency' => $book->currencyCode($business),
                'opening_minor' => $opening, 'cash_in_minor' => $moved['in'], 'cash_out_minor' => $moved['out'],
                'counted_minor' => $counted, 'collected_minor' => $collected,
                'collected_by' => trim((string) ($data['collected_by'] ?? '')) ?: null,
                'payment_mode_ids' => $modeIds, 'include_unmarked' => $unmarked,
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'created_by' => $actor->id,
            ]);
        });
    }

    private function amount(string $currency, string $field, string $value): int
    {
        try {
            return Money::fromDecimal($value, $currency)->amountMinor;
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
