<?php

namespace App\Console\Commands;

use App\Health\BalanceDriftCheck;
use App\Models\Book;
use App\Models\Entry;
use App\Models\MoneyAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes the cached totals on books and money accounts from the ledger and reports drift.
 * Run nightly; `--fix` rewrites the cache from the ledger (the ledger is the truth).
 */
class ReconcileCashbookBalances extends Command
{
    protected $signature = 'cashbooks:reconcile-balances {--business= : Only this business id} {--fix : Correct any drift found}';

    protected $description = 'Check cached book and account totals against the ledger';

    public function handle(): int
    {
        $drift = 0;
        $business = $this->option('business');

        Book::withoutGlobalScopes()->when($business, fn ($q) => $q->where('business_id', $business))->orderBy('id')->each(function (Book $book) use (&$drift): void {
            $row = DB::table('entries')->where('book_id', $book->id)->whereNull('deleted_at')->selectRaw(
                'coalesce(sum(case when is_transfer = '.(DB::getDriverName() === 'pgsql' ? 'false' : '0').' and type = 1 then amount_minor else 0 end), 0) as cash_in,'
                .' coalesce(sum(case when is_transfer = '.(DB::getDriverName() === 'pgsql' ? 'false' : '0').' and type = 2 then amount_minor else 0 end), 0) as cash_out,'
                .' count(*) as entries_count, max(entry_at) as last_entry_at'
            )->first();

            $live = ['cached_in_minor' => (int) $row->cash_in, 'cached_out_minor' => (int) $row->cash_out, 'cached_entries_count' => (int) $row->entries_count];
            $cached = $book->only(array_keys($live));

            if ($live !== $cached) {
                $drift++;
                $this->warn("Book {$book->ulid}: cached ".json_encode($cached).' but ledger says '.json_encode($live));

                if ($this->option('fix')) {
                    Book::withoutGlobalScopes()->whereKey($book->id)->update($live + ['last_entry_at' => $row->last_entry_at]);
                }
            }
        });

        MoneyAccount::withoutGlobalScopes()->when($business, fn ($q) => $q->where('business_id', $business))->orderBy('id')->each(function (MoneyAccount $account) use (&$drift): void {
            $row = Entry::withoutGlobalScopes()->where('account_id', $account->id)->whereNull('deleted_at')->toBase()->selectRaw(
                'coalesce(sum(case when type = 1 then amount_minor else -amount_minor end), 0) as net'
            )->first();

            $live = $account->opening_balance_minor + (int) $row->net;

            if ($live !== $account->cached_balance_minor) {
                $drift++;
                $this->warn("Account {$account->ulid}: cached {$account->cached_balance_minor} but ledger says {$live}");

                if ($this->option('fix')) {
                    MoneyAccount::withoutGlobalScopes()->whereKey($account->id)->update(['cached_balance_minor' => $live]);
                }
            }
        });

        if ($business === null) {
            // The health check `balance-drift` reads this; drift that was just fixed counts as resolved.
            Cache::forever(BalanceDriftCheck::CACHE_KEY, ['at' => now()->toDateTimeString(), 'drift' => $this->option('fix') ? 0 : $drift, 'found' => $drift]);
        }

        $this->info($drift === 0 ? 'No drift found.' : "{$drift} item(s) drifted".($this->option('fix') ? ' and were corrected.' : '.'));

        return $drift === 0 || $this->option('fix') ? self::SUCCESS : self::FAILURE;
    }
}
