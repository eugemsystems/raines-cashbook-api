<?php

namespace App\Services\Cashbooks;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Fx\FxRateUnavailable;
use App\Services\FxService;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A transfer moves money between two of the business's own accounts. It writes a
 * cash-out leg and a cash-in leg (plus an optional fee expense) atomically, flagged
 * `is_transfer` so income/expense totals never count it twice. Editing or deleting
 * a transfer rewrites or removes all legs together.
 */
class TransferService
{
    public function __construct(
        private readonly EntryService $entries,
        private readonly EntryInputResolver $resolve,
        private readonly FxService $fx,
        private readonly AmountParser $parser,
    ) {}

    /**
     * @param  array<string, mixed>  $data  from_account_id, to_account_id, amount, amount_to?, fx_rate?, fee?, fee_category_id?, occurred_at?, note?
     */
    public function create(Business $business, User $actor, Book $book, array $data, ?string $ip = null): Transfer
    {
        return DB::transaction(function () use ($business, $actor, $book, $data, $ip): Transfer {
            $this->assertOpen($business, $book);
            $plan = $this->plan($business, $data);

            $transfer = Transfer::create([
                'business_id' => $business->id,
                'book_id' => $book->id,
                'from_account_id' => $plan['from']->id,
                'to_account_id' => $plan['to']->id,
                'amount_from_minor' => $plan['amount_from'],
                'amount_to_minor' => $plan['amount_to'],
                'fx_rate' => $plan['rate'],
                'fee_minor' => $plan['fee'],
                'fee_category_id' => $plan['fee_category']?->id,
                'occurred_at' => $plan['at'],
                'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->writeLegs($business, $actor, $book, $transfer, $plan, $ip);

            return $transfer;
        });
    }

    /**
     * Full replacement of the transfer's details (legs are rewritten together).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, User $actor, Transfer $transfer, array $data, ?string $ip = null): Transfer
    {
        return DB::transaction(function () use ($business, $actor, $transfer, $data, $ip): Transfer {
            $transfer = Transfer::query()->forBusiness($business)->whereKey($transfer->id)->lockForUpdate()->firstOrFail(); // serialise concurrent edits
            $book = Book::query()->forBusiness($business)->findOrFail($transfer->book_id);
            $this->assertOpen($business, $book);
            $plan = $this->plan($business, $data);

            $this->removeLegs($business, $actor, $transfer, $ip);

            $transfer->fill([
                'from_account_id' => $plan['from']->id,
                'to_account_id' => $plan['to']->id,
                'amount_from_minor' => $plan['amount_from'],
                'amount_to_minor' => $plan['amount_to'],
                'fx_rate' => $plan['rate'],
                'fee_minor' => $plan['fee'],
                'fee_category_id' => $plan['fee_category']?->id,
                'occurred_at' => $plan['at'],
                'note' => $data['note'] ?? null,
            ])->save();

            $this->writeLegs($business, $actor, $book, $transfer, $plan, $ip);

            return $transfer;
        });
    }

    public function delete(Business $business, User $actor, Transfer $transfer, ?string $ip = null): void
    {
        DB::transaction(function () use ($business, $actor, $transfer, $ip): void {
            $transfer = Transfer::query()->forBusiness($business)->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $book = Book::query()->forBusiness($business)->findOrFail($transfer->book_id);
            $this->assertOpen($business, $book);
            $this->removeLegs($business, $actor, $transfer, $ip);
            $transfer->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{from: MoneyAccount, to: MoneyAccount, amount_from: int, amount_to: int, rate: string|null, fee: int, fee_category: Category|null, at: CarbonInterface}
     */
    private function plan(Business $business, array $data): array
    {
        $from = $this->resolve->account($business, (string) $data['from_account_id']);
        $to = $this->resolve->account($business, (string) $data['to_account_id']);

        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_account_id' => 'Choose two different accounts.']);
        }

        $fromCurrency = Currency::of($from->currency);
        $toCurrency = Currency::of($to->currency);
        $amountFrom = $this->parse((string) $data['amount'], $fromCurrency, 'amount');

        $rate = null;
        $amountTo = $amountFrom;

        if ($from->currency !== $to->currency) {
            if (! blank($data['amount_to'] ?? null)) {
                $amountTo = $this->parse((string) $data['amount_to'], $toCurrency, 'amount_to');
                // rate = how many "to" major units one "from" major unit bought, kept for the record
                $rate = bcdiv(bcdiv((string) $amountTo, $toCurrency->minorPerMajor(), 12), bcdiv((string) $amountFrom, $fromCurrency->minorPerMajor(), 12), 10);
            } else {
                try {
                    $converted = ! blank($data['fx_rate'] ?? null) && is_numeric($data['fx_rate']) && bccomp((string) $data['fx_rate'], '0', 10) > 0
                        ? $this->fx->convertAtRate(Money::of($amountFrom, $fromCurrency), $toCurrency, bcadd((string) $data['fx_rate'], '0', 10))
                        : $this->fx->convert(Money::of($amountFrom, $fromCurrency), $toCurrency);
                } catch (FxRateUnavailable) {
                    throw ValidationException::withMessages(['amount_to' => "No exchange rate is available for {$from->currency} to {$to->currency}; enter the amount received."]);
                }

                $amountTo = $converted['money']->amountMinor;
                $rate = $converted['rate'];
            }

            if ($amountTo <= 0) {
                throw ValidationException::withMessages(['amount_to' => 'The received amount rounds to zero.']);
            }
        }

        $fee = blank($data['fee'] ?? null) ? 0 : $this->parse((string) $data['fee'], $fromCurrency, 'fee');
        $feeCategory = blank($data['fee_category_id'] ?? null) ? null : $this->resolve->category($business, (string) $data['fee_category_id'], EntryType::CashOut);

        try {
            $at = blank($data['occurred_at'] ?? null) ? now()->utc() : Date::parse((string) $data['occurred_at'], $business->timezone)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['occurred_at' => 'Enter a valid date and time.']);
        }

        return ['from' => $from, 'to' => $to, 'amount_from' => $amountFrom, 'amount_to' => $amountTo, 'rate' => $rate, 'fee' => $fee, 'fee_category' => $feeCategory, 'at' => $at];
    }

    private function parse(string $expression, Currency $currency, string $field): int
    {
        try {
            return $this->parser->parse($expression, $currency);
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /**
     * @param  array{from: MoneyAccount, to: MoneyAccount, amount_from: int, amount_to: int, rate: string|null, fee: int, fee_category: Category|null, at: CarbonInterface}  $plan
     */
    private function writeLegs(Business $business, User $actor, Book $book, Transfer $transfer, array $plan, ?string $ip): void
    {
        $note = $transfer->note;

        $this->entries->createLeg($business, $actor, $book, $plan['from'], EntryType::CashOut, $plan['amount_from'], $plan['at'], $transfer->id, true, null, trim("Transfer to {$plan['to']->name} {$note}"), $ip);
        $this->entries->createLeg($business, $actor, $book, $plan['to'], EntryType::CashIn, $plan['amount_to'], $plan['at'], $transfer->id, true, null, trim("Transfer from {$plan['from']->name} {$note}"), $ip);

        if ($plan['fee'] > 0) {
            $this->entries->createLeg($business, $actor, $book, $plan['from'], EntryType::CashOut, $plan['fee'], $plan['at'], $transfer->id, false, $plan['fee_category']?->id, 'Transfer fee', $ip);
        }
    }

    private function removeLegs(Business $business, User $actor, Transfer $transfer, ?string $ip): void
    {
        Entry::query()->forBusiness($business)->where('transfer_id', $transfer->id)->lockForUpdate()->get()
            ->each(fn (Entry $leg) => $this->entries->deleteLeg($actor, $leg, $ip));
    }

    private function assertOpen(Business $business, Book $book): void
    {
        if ($book->business_id !== $business->id) {
            throw ValidationException::withMessages(['book_id' => 'Unknown book.']);
        }

        if ($book->archived_at !== null) {
            throw new BusinessRuleException('book_archived', 'This book is archived.');
        }
    }
}
