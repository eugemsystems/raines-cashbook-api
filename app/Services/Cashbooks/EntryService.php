<?php

namespace App\Services\Cashbooks;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessFxOverride;
use App\Models\Category;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Fx\FxRateUnavailable;
use App\Services\FxService;
use App\Services\Insights\AnomalyService;
use App\Services\ModuleManager;
use App\Services\Rules\RuleEngine;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Every write to the ledger goes through here: one transaction per change that
 * (1) writes the entry, (2) keeps the cached book/account totals in step and
 * (3) appends a hash-chained revision.
 */
class EntryService
{
    /** Money-related keys: changing any of them means the amount must be sent again. */
    private const MONEY_KEYS = ['amount', 'account_id', 'tax_code_id', 'amount_includes_tax', 'fx_rate'];

    public function __construct(
        private readonly EntryInputResolver $resolve,
        private readonly LedgerAggregates $aggregates,
        private readonly EntryRevisionWriter $revisions,
        private readonly FxService $fx,
        private readonly AmountParser $parser,
        private readonly RuleEngine $rules,
    ) {}

    /**
     * @param  array<string, mixed>  $data  type, amount (expression), entry_at, account_id, contact_id|contact{}, category_id,
     *                                      payment_mode_id, tax_code_id, amount_includes_tax, fx_rate, remarks, custom{}, tag_ids[]
     */
    public function create(Business $business, User $actor, Book $book, array $data, ?string $ip = null, string $source = 'manual'): Entry
    {
        $entry = $this->store($business, $actor, $book, $data, $ip, $source);

        // Entry-time alerts (docs §21.7): only for hand-typed entries, never allowed to break saving.
        if (in_array($source, ['manual', 'api'], true) && ! $entry->is_transfer) {
            $this->entryTimeAlerts($business, $entry);
        }

        return $entry;
    }

    private function entryTimeAlerts(Business $business, Entry $entry): void
    {
        try {
            if (! app(ModuleManager::class)->isEnabled('insights')) {
                return;
            }

            app(AnomalyService::class)->checkEntry($business, $entry);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @param array<string, mixed> $data */
    private function store(Business $business, User $actor, Book $book, array $data, ?string $ip, string $source): Entry
    {
        return DB::transaction(function () use ($business, $actor, $book, $data, $ip, $source): Entry {
            $this->assertBookOpen($business, $book);
            $at = $this->entryAt($business, $data['entry_at'] ?? null);
            $this->assertPeriodOpen($business, $book, $at);

            $data = $this->rules->fillCreate($business, $book, $data, $source);
            $type = EntryType::fromKey((string) $data['type']);
            $account = $this->resolve->account($business, $this->nullableString($data, 'account_id'), $book->currencyCode($business));
            $tax = $this->tax($business, $this->nullableString($data, 'tax_code_id'));

            $columns = $this->money($business, $account, $tax, (string) ($data['amount'] ?? ''), $data, $at)
                + $this->references($business, $book, $type, $data);

            $entry = new Entry($columns);
            $entry->business_id = $business->id;
            $entry->book_id = $book->id;
            $entry->account_id = $account->id;
            $entry->type = $type;
            $entry->entry_at = $at;
            $entry->source = $source;
            $entry->import_batch_id = isset($data['import_batch_id']) ? (int) $data['import_batch_id'] : null;
            $entry->created_by = $actor->id;
            $entry->updated_by = $actor->id;
            $entry->version = 1;
            $entry->save();

            $entry->tags()->sync($this->resolve->tagIds($business, $this->tagList($data['tag_ids'] ?? [])));
            $this->aggregates->apply($entry, 1);
            $this->revisions->record($entry, 'created', ['after' => $this->snapshot($entry)], $actor->id, $ip);

            return $entry;
        });
    }

    /**
     * Partial update with an optimistic lock: `$expectedVersion` must be the version the client last saw.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, User $actor, Entry $entry, array $data, int $expectedVersion, ?string $ip = null): Entry
    {
        return DB::transaction(function () use ($business, $actor, $entry, $data, $expectedVersion, $ip): Entry {
            $entry = $this->lock($business, $entry);
            $this->assertEditable($entry, $expectedVersion);
            $book = $entry->book()->firstOrFail();
            $this->assertBookOpen($business, $book);
            $this->assertPeriodOpen($business, $book, $entry->entry_at);
            array_key_exists('entry_at', $data) && $this->assertPeriodOpen($business, $book, $this->entryAt($business, $data['entry_at']));

            $before = $this->snapshot($entry);
            $type = isset($data['type']) ? EntryType::fromKey((string) $data['type']) : $entry->type;

            $moneyChanged = array_intersect(self::MONEY_KEYS, array_keys($data)) !== [];

            if ($moneyChanged && ! array_key_exists('amount', $data)) {
                throw ValidationException::withMessages(['amount' => 'Send the amount again when changing the account, tax or exchange rate.']);
            }

            $this->aggregates->apply($entry, -1);

            if ($moneyChanged) {
                $account = array_key_exists('account_id', $data)
                    ? $this->resolve->account($business, $this->nullableString($data, 'account_id'), $book->currencyCode($business))
                    : MoneyAccount::query()->forBusiness($business)->findOrFail($entry->account_id);
                $tax = array_key_exists('tax_code_id', $data)
                    ? $this->tax($business, $this->nullableString($data, 'tax_code_id'))
                    : ($entry->tax_code_id !== null ? TaxCode::query()->forBusiness($business)->find($entry->tax_code_id) : null);
                $at = array_key_exists('entry_at', $data) ? $this->entryAt($business, $data['entry_at']) : $entry->entry_at;

                $entry->fill($this->money($business, $account, $tax, (string) $data['amount'], $data, $at));
                $entry->account_id = $account->id;
            }

            if (array_key_exists('entry_at', $data)) {
                $entry->entry_at = $this->entryAt($business, $data['entry_at']);
            }

            $entry->type = $type;
            $entry->fill($this->references($business, $book, $type, $data, $entry));
            $entry->updated_by = $actor->id;
            $entry->version = $entry->version + 1;
            $entry->save();

            if (array_key_exists('tag_ids', $data)) {
                $entry->tags()->sync($this->resolve->tagIds($business, $this->tagList($data['tag_ids'])));
            }

            $this->aggregates->apply($entry, 1);

            $after = $this->snapshot($entry);
            $changed = array_keys(array_filter($after, fn ($value, $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));
            $this->revisions->record($entry, 'updated', [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
            ], $actor->id, $ip);

            return $entry;
        });
    }

    /** @param bool $refreshLast false when deleting many in a row: the caller then calls LedgerAggregates::refreshLastEntry once */
    public function delete(Business $business, User $actor, Entry $entry, ?string $ip = null, bool $refreshLast = true): void
    {
        DB::transaction(function () use ($business, $actor, $entry, $ip, $refreshLast): void {
            $entry = $this->lock($business, $entry);
            $this->assertNotTransferLeg($entry);
            $this->assertNotReconciled($entry);
            $this->assertEntryPeriodOpen($business, $entry);

            $this->aggregates->apply($entry, -1, false);
            $entry->deleted_by = $actor->id;
            $entry->version = $entry->version + 1;
            $entry->save();
            $entry->delete();
            $refreshLast && $this->aggregates->refreshLastEntry($entry->book_id);

            $this->revisions->record($entry, 'deleted', ['before' => $this->snapshot($entry)], $actor->id, $ip);
        });
    }

    /**
     * Puts an entry's fields back to earlier values (from its revision chain), as a new change: nothing is erased.
     * Used to undo what an accounting firm changed.
     *
     * @param  array<string, mixed>  $values  snapshot keys and values, as EntryService::snapshot gives them
     */
    public function revertTo(Business $business, User $actor, Entry $entry, array $values, ?string $ip = null): Entry
    {
        return DB::transaction(function () use ($business, $actor, $entry, $values, $ip): Entry {
            $entry = $this->lock($business, $entry);
            $this->assertNotTransferLeg($entry);
            $this->assertNotReconciled($entry);
            $book = $entry->book()->firstOrFail();
            $this->assertBookOpen($business, $book);
            $this->assertPeriodOpen($business, $book, $entry->entry_at);

            $before = $this->snapshot($entry);
            $this->aggregates->apply($entry, -1);

            foreach ($values as $key => $value) {
                match ($key) {
                    'type' => $entry->type = EntryType::fromKey((string) $value),
                    'entry_at' => $entry->entry_at = Carbon::parse((string) $value, 'UTC'),
                    'book_id' => null, // moving between cashbooks is not undone here
                    default => $entry->setAttribute($key, $value),
                };
            }

            $this->assertPeriodOpen($business, $book, $entry->entry_at);
            $entry->updated_by = $actor->id;
            $entry->version = $entry->version + 1;
            $entry->save();
            $this->aggregates->apply($entry, 1);

            $after = $this->snapshot($entry);
            $changed = array_keys(array_filter($after, fn ($value, $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));
            $this->revisions->record($entry, 'updated', [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
                'undo' => true,
            ], $actor->id, $ip);

            return $entry;
        });
    }

    public function restore(Business $business, User $actor, Entry $entry, ?string $ip = null): Entry
    {
        return DB::transaction(function () use ($business, $actor, $entry, $ip): Entry {
            $entry = Entry::withTrashed()->forBusiness($business)->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if (! $entry->trashed()) {
                throw new BusinessRuleException('not_deleted', 'That entry is not deleted.');
            }

            $this->assertNotTransferLeg($entry);
            $minutes = (int) config('business_permissions.entry_undo_window_minutes', 60);

            if ($entry->deleted_at === null || $entry->deleted_at->lessThan(now()->subMinutes($minutes))) {
                throw new BusinessRuleException('undo_window_expired', "An entry can only be restored within {$minutes} minutes of deleting it.");
            }

            $book = Book::query()->forBusiness($business)->findOrFail($entry->book_id);
            $this->assertBookOpen($business, $book);
            $this->assertPeriodOpen($business, $book, $entry->entry_at);

            $entry->restore();
            $entry->deleted_by = null;
            $entry->updated_by = $actor->id;
            $entry->version = $entry->version + 1;
            $entry->save();

            $this->aggregates->apply($entry, 1);
            $this->revisions->record($entry, 'restored', ['after' => $this->snapshot($entry)], $actor->id, $ip);

            return $entry;
        });
    }

    public function move(Business $business, User $actor, Entry $entry, Book $target, ?string $ip = null): Entry
    {
        return DB::transaction(function () use ($business, $actor, $entry, $target, $ip): Entry {
            $entry = $this->lock($business, $entry);
            $this->assertNotTransferLeg($entry);
            $this->assertNotReconciled($entry);
            $this->assertBookOpen($business, $target);

            if ($target->id === $entry->book_id) {
                return $entry;
            }

            $this->assertEntryPeriodOpen($business, $entry);
            $this->assertPeriodOpen($business, $target, $entry->entry_at);
            $this->assertSameCurrency($business, $entry, $target);

            $from = $entry->book_id;
            $this->aggregates->apply($entry, -1);
            $entry->book_id = $target->id;
            $entry->updated_by = $actor->id;
            $entry->version = $entry->version + 1;
            $entry->save();
            $this->aggregates->apply($entry, 1);
            $this->aggregates->refreshLastEntry($from);

            $this->revisions->record($entry, 'moved', ['before' => ['book_id' => $from], 'after' => ['book_id' => $target->id]], $actor->id, $ip);

            return $entry;
        });
    }

    /** USD and ZiG never mix in one cashbook: an entry only moves or copies into a cashbook of its own currency. */
    private function assertSameCurrency(Business $business, Entry $entry, Book $target): void
    {
        $currency = $target->currencyCode($business);

        if ($entry->currency !== $currency) {
            throw new BusinessRuleException('currency_mismatch', "This entry is in {$entry->currency} and that cashbook is in {$currency}. Entries can only move to a cashbook in the same currency.");
        }
    }

    public function copy(Business $business, User $actor, Entry $entry, Book $target, ?string $ip = null): Entry
    {
        return DB::transaction(function () use ($business, $actor, $entry, $target, $ip): Entry {
            $this->assertNotTransferLeg($entry);
            $this->assertBookOpen($business, $target);
            $this->assertPeriodOpen($business, $target, $entry->entry_at);
            $this->assertSameCurrency($business, $entry, $target);

            $copy = $entry->replicate(['ulid', 'version', 'deleted_at', 'deleted_by', 'transfer_id', 'is_transfer', 'cleared_at', 'reconciliation_id']);
            $copy->business_id = $business->id;
            $copy->book_id = $target->id;
            $copy->source = 'duplicate';
            $copy->created_by = $actor->id;
            $copy->updated_by = $actor->id;
            $copy->version = 1;
            $copy->save();
            $copy->tags()->sync($entry->tags()->pluck('tags.id')->all());

            $this->aggregates->apply($copy, 1);
            $this->revisions->record($copy, 'created', ['after' => $this->snapshot($copy), 'copied_from' => $entry->id], $actor->id, $ip);

            return $copy;
        });
    }

    /**
     * One side of a transfer (or its fee). Called only by TransferService, inside its transaction.
     */
    public function createLeg(Business $business, User $actor, Book $book, MoneyAccount $account, EntryType $type, int $amountMinor, CarbonInterface $at, int $transferId, bool $isTransfer, ?int $categoryId, ?string $remarks, ?string $ip): Entry
    {
        $this->assertPeriodOpen($business, $book, $at);
        [$base, $rate] = $this->toBase($business, Money::of($amountMinor, $account->currency), null, $at);

        $entry = new Entry([
            'amount_minor' => $amountMinor,
            'currency' => $account->currency,
            'fx_rate' => $rate,
            'base_amount_minor' => $base,
            'category_id' => $categoryId,
            'remarks' => $remarks,
        ]);
        $entry->business_id = $business->id;
        $entry->book_id = $book->id;
        $entry->account_id = $account->id;
        $entry->type = $type;
        $entry->entry_at = $at;
        $entry->source = 'transfer';
        $entry->transfer_id = $transferId;
        $entry->is_transfer = $isTransfer;
        $entry->created_by = $actor->id;
        $entry->updated_by = $actor->id;
        $entry->version = 1;
        $entry->save();

        $this->aggregates->apply($entry, 1);
        $this->revisions->record($entry, 'created', ['after' => $this->snapshot($entry)], $actor->id, $ip);

        return $entry;
    }

    /** Removes a transfer leg. Called only by TransferService. */
    public function deleteLeg(User $actor, Entry $entry, ?string $ip): void
    {
        $this->assertNotReconciled($entry);
        $book = Book::query()->find($entry->book_id);
        $book === null || $this->assertPeriodOpen(Business::query()->findOrFail($book->business_id), $book, $entry->entry_at);
        $this->aggregates->apply($entry, -1);
        $entry->deleted_by = $actor->id;
        $entry->version = $entry->version + 1;
        $entry->save();
        $entry->delete();
        $this->aggregates->refreshLastEntry($entry->book_id);
        $this->revisions->record($entry, 'deleted', ['before' => $this->snapshot($entry)], $actor->id, $ip);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Entry $entry): array
    {
        return [
            'book_id' => $entry->book_id,
            'account_id' => $entry->account_id,
            'type' => $entry->type->key(),
            'amount_minor' => $entry->amount_minor,
            'currency' => $entry->currency,
            'fx_rate' => $entry->fx_rate,
            'base_amount_minor' => $entry->base_amount_minor,
            'entry_at' => $entry->entry_at->copy()->utc()->format('Y-m-d H:i:s'),
            'contact_id' => $entry->contact_id,
            'category_id' => $entry->category_id,
            'payment_mode_id' => $entry->payment_mode_id,
            'tax_code_id' => $entry->tax_code_id,
            'net_amount_minor' => $entry->net_amount_minor,
            'tax_amount_minor' => $entry->tax_amount_minor,
            'remarks' => $entry->remarks,
            'custom' => $entry->custom,
        ];
    }

    private function lock(Business $business, Entry $entry): Entry
    {
        return Entry::query()->forBusiness($business)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
    }

    private function assertEditable(Entry $entry, int $expectedVersion): void
    {
        $this->assertNotTransferLeg($entry);
        $this->assertNotReconciled($entry);

        if ($entry->version !== $expectedVersion) {
            throw new ConflictHttpException('This entry was changed by someone else. Reload it and try again.');
        }
    }

    /** A reconciled entry is part of a closed statement period: reopen the reconciliation to change it. */
    private function assertNotReconciled(Entry $entry): void
    {
        if ($entry->reconciliation_id !== null) {
            throw new BusinessRuleException('entry_reconciled', 'This entry has been reconciled. Reopen the reconciliation to change it.');
        }
    }

    private function assertNotTransferLeg(Entry $entry): void
    {
        if ($entry->transfer_id !== null) {
            throw new BusinessRuleException('transfer_entry', 'This entry is part of a transfer; change the transfer instead.');
        }
    }

    private function assertBookOpen(Business $business, Book $book): void
    {
        if ($book->business_id !== $business->id) {
            throw ValidationException::withMessages(['book_id' => 'Unknown book.']);
        }

        if ($book->archived_at !== null) {
            throw new BusinessRuleException('book_archived', 'This book is archived. Unarchive it to change entries.');
        }
    }

    /** A book can be closed up to a date (Book::locked_until, in the business timezone): nothing dated on or before it may change. */
    private function assertPeriodOpen(Business $business, Book $book, CarbonInterface $at): void
    {
        if ($book->locked_until === null) {
            return;
        }

        $day = $at->copy()->setTimezone($business->timezone)->toDateString();
        $lock = $book->locked_until->toDateString();

        if ($day <= $lock) {
            throw new BusinessRuleException('period_locked', "This book is closed up to {$lock}. Reopen the period to change entries dated on or before it.");
        }
    }

    private function assertEntryPeriodOpen(Business $business, Entry $entry): void
    {
        $book = Book::query()->find($entry->book_id);
        $book === null || $this->assertPeriodOpen($business, $book, $entry->entry_at);
    }

    private function tax(Business $business, ?string $ulid): ?TaxCode
    {
        return $ulid === null ? null : $this->resolve->taxCode($business, $ulid);
    }

    /**
     * Interprets the date in the business timezone unless it carries its own offset; stored in UTC.
     */
    private function entryAt(Business $business, mixed $value): CarbonInterface
    {
        if ($value === null || $value === '') {
            return now()->utc();
        }

        try {
            return Date::parse((string) $value, $business->timezone)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['entry_at' => 'Enter a valid date and time.']);
        }
    }

    /**
     * Amount, tax split and base-currency snapshot.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function money(Business $business, MoneyAccount $account, ?TaxCode $tax, string $expression, array $data, CarbonInterface $at): array
    {
        $currency = Currency::of($account->currency);

        try {
            $typed = $this->parser->parse($expression, $currency);
        } catch (InvalidAmountException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $net = $taxAmount = null;
        $gross = $typed;

        if ($tax !== null) {
            $inclusive = (bool) ($data['amount_includes_tax'] ?? $tax->inclusive_default);
            ['gross' => $gross, 'net' => $net, 'tax' => $taxAmount] = TaxCalculator::split($typed, $tax->rate_bps, $inclusive);
        }

        [$base, $rate] = $this->toBase($business, Money::of($gross, $currency), $data['fx_rate'] ?? null, $at);

        return [
            'amount_minor' => $gross,
            'currency' => $currency->code,
            'fx_rate' => $rate,
            'base_amount_minor' => $base,
            'tax_code_id' => $tax?->id,
            'net_amount_minor' => $net,
            'tax_amount_minor' => $taxAmount,
        ];
    }

    /**
     * @return array{0: int, 1: string|null} base amount (minor) and the applied rate (null when no conversion)
     */
    private function toBase(Business $business, Money $money, mixed $manualRate, CarbonInterface $at): array
    {
        if ($money->currency->code === $business->currency) {
            return [$money->amountMinor, null];
        }

        try {
            if ($manualRate !== null && $manualRate !== '') {
                if (! is_numeric($manualRate) || bccomp((string) $manualRate, '0', 10) <= 0) {
                    throw ValidationException::withMessages(['fx_rate' => 'The exchange rate must be greater than zero.']);
                }

                $converted = $this->fx->convertAtRate($money, Currency::of($business->currency), bcadd((string) $manualRate, '0', 10));
            } elseif (($own = BusinessFxOverride::rateFor($business, $money->currency->code, $business->currency)) !== null) {
                $converted = $this->fx->convertAtRate($money, Currency::of($business->currency), $own); // the business's own rate beats the platform's
            } else {
                $converted = $this->fx->convert($money, $business->currency, $at);
            }
        } catch (FxRateUnavailable) {
            // A cashbook in another currency (USD and ZiG side by side) needs no rate: its totals are kept in its own
            // currency. Without a rate there is no base figure, so none is stored (0, rate null) rather than a guess.
            return [0, null];
        }

        return [$converted['money']->amountMinor, $converted['rate']];
    }

    /**
     * Contact, category, payment mode, remarks and custom values (only the keys present on update).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function references(Business $business, Book $book, EntryType $type, array $data, ?Entry $existing = null): array
    {
        $out = [];
        $creating = $existing === null;
        $currentCategoryId = $existing?->category_id;

        if ($creating || array_key_exists('contact_id', $data) || array_key_exists('contact', $data)) {
            $contact = $this->resolve->contact($business, $this->nullableString($data, 'contact_id'), isset($data['contact']) ? (array) $data['contact'] : null);
            $out['contact_id'] = $contact?->id;
        }

        if ($creating || array_key_exists('category_id', $data) || ($currentCategoryId !== null && $existing->type !== $type)) {
            $ulid = array_key_exists('category_id', $data)
                ? $this->nullableString($data, 'category_id')
                : ($currentCategoryId !== null ? Category::query()->forBusiness($business)->whereKey($currentCategoryId)->value('ulid') : null);
            $out['category_id'] = $ulid === null ? null : $this->resolve->category($business, $ulid, $type)->id;
        }

        if ($creating || array_key_exists('payment_mode_id', $data)) {
            $ulid = $this->nullableString($data, 'payment_mode_id');
            $out['payment_mode_id'] = $ulid === null ? null : $this->resolve->paymentMode($business, $ulid)->id;
        }

        if ($creating || array_key_exists('remarks', $data)) {
            $remarks = isset($data['remarks']) ? trim((string) $data['remarks']) : null;
            $out['remarks'] = $remarks === '' ? null : $remarks;
        }

        if ($creating || array_key_exists('custom', $data)) {
            $custom = $this->resolve->customValues($business, $book, (array) ($data['custom'] ?? []));
            $out['custom'] = $custom === [] ? null : $custom;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function tagList(mixed $value): array
    {
        return array_values(array_map('strval', (array) $value));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return $value === null || $value === '' ? null : (string) $value;
    }
}
