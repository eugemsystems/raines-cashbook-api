<?php

namespace App\Services\Cashbooks;

use App\Enums\EntryType;
use App\Models\Book;
use App\Models\Entry;
use App\Models\MoneyAccount;

/**
 * Keeps the cached totals on books and money accounts in step with entry writes.
 * Call inside the same transaction as the write. `cashbooks:reconcile-balances`
 * recomputes them from the ledger and reports drift.
 */
class LedgerAggregates
{
    private bool $buffering = false;

    /** @var array<int, array<string, int>> */
    private array $bookCounters = [];

    /** @var array<int, string> */
    private array $bookLast = [];

    /** @var array<int, int> */
    private array $accountDeltas = [];

    /**
     * Runs `$work` while collecting the changes, then writes the sums to books and money accounts in one go.
     * Call inside a transaction. (Postgres slows down badly when one row is updated thousands of times in one transaction.)
     */
    public function buffered(\Closure $work): void
    {
        if ($this->buffering) {
            $work();

            return;
        }

        $this->buffering = true;
        $this->bookCounters = $this->bookLast = $this->accountDeltas = [];

        try {
            $work();
            $this->flush();
        } finally {
            $this->buffering = false;
            $this->bookCounters = $this->bookLast = $this->accountDeltas = [];
        }
    }

    /** Entries added to a book during buffered() whose count is not written yet. */
    public function pendingEntries(int $bookId): int
    {
        return $this->bookCounters[$bookId]['cached_entries_count'] ?? 0;
    }

    private function flush(): void
    {
        foreach ($this->bookCounters as $bookId => $counters) {
            Book::withoutGlobalScopes()->whereKey($bookId)->incrementEach($counters);
        }

        foreach ($this->bookLast as $bookId => $last) {
            Book::withoutGlobalScopes()->whereKey($bookId)
                ->where(fn ($q) => $q->whereNull('last_entry_at')->orWhere('last_entry_at', '<', $last))
                ->update(['last_entry_at' => $last]);
        }

        foreach ($this->accountDeltas as $accountId => $delta) {
            MoneyAccount::withoutGlobalScopes()->whereKey($accountId)->incrementEach(['cached_balance_minor' => $delta]);
        }
    }

    /** @param int $direction +1 when the entry starts counting, -1 when it stops */
    public function apply(Entry $entry, int $direction, bool $refreshLast = true): void
    {
        $counters = ['cached_entries_count' => $direction];

        if (! $entry->is_transfer) {
            $column = $entry->type === EntryType::CashIn ? 'cached_in_minor' : 'cached_out_minor';
            $counters[$column] = $entry->amount_minor * $direction; // in the cashbook's own currency
        }

        if ($this->buffering && ($direction > 0 || ! $refreshLast)) {
            foreach ($counters as $k => $v) {
                $this->bookCounters[$entry->book_id][$k] = ($this->bookCounters[$entry->book_id][$k] ?? 0) + $v;
            }

            $at = $entry->entry_at->format('Y-m-d H:i:s');
            $direction > 0 && (! isset($this->bookLast[$entry->book_id]) || $this->bookLast[$entry->book_id] < $at) && $this->bookLast[$entry->book_id] = $at;
            $this->accountDeltas[$entry->account_id] = ($this->accountDeltas[$entry->account_id] ?? 0) + $entry->type->sign() * $entry->amount_minor * $direction;

            return;
        }

        Book::withoutGlobalScopes()->whereKey($entry->book_id)->incrementEach($counters);

        MoneyAccount::withoutGlobalScopes()->whereKey($entry->account_id)->incrementEach([
            'cached_balance_minor' => $entry->type->sign() * $entry->amount_minor * $direction,
        ]);

        if ($direction > 0) {
            // Adding can only move the newest date forward: no need to rescan the book.
            Book::withoutGlobalScopes()->whereKey($entry->book_id)
                ->where(fn ($q) => $q->whereNull('last_entry_at')->orWhere('last_entry_at', '<', $entry->entry_at))
                ->update(['last_entry_at' => $entry->entry_at]);
        } elseif ($refreshLast) {
            $this->refreshLastEntry($entry->book_id);
        }
    }

    public function refreshLastEntry(int $bookId): void
    {
        $last = Entry::withoutGlobalScopes()->where('book_id', $bookId)->whereNull('deleted_at')->max('entry_at');

        Book::withoutGlobalScopes()->whereKey($bookId)->update(['last_entry_at' => $last]);
    }
}
