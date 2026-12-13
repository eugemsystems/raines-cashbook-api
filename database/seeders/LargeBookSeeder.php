<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Business;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bulk-inserts a large ledger for load and EXPLAIN checks (docs §14.3): rows go straight into `entries` in batches,
 * bypassing EntryService (no revisions), then the book and account totals are set once, so 1 M rows take minutes, not hours.
 * Usage: `LargeBookSeeder::seed(1_000_000)` or `php artisan db:seed --class=LargeBookSeeder` (LARGE_BOOK_ROWS, default 100 000).
 * Test data only: the revision chain is not written, so `ledger:verify` style checks do not apply to this business.
 */
class LargeBookSeeder extends Seeder
{
    public function run(): void
    {
        self::seed((int) (getenv('LARGE_BOOK_ROWS') ?: 100000));
    }

    /** @return array{business: Business, book: Book} */
    public static function seed(int $rows): array
    {
        (new BusinessTaxonomySeeder)->run();
        $user = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Large '.Str::random(5)]);
        $book = Book::query()->forBusiness($business)->firstOrFail();
        $account = MoneyAccount::query()->forBusiness($business)->where('is_default', true)->firstOrFail();
        $start = now()->subYears(3)->startOfDay();
        $in = 0;
        $out = 0;
        $batch = [];

        for ($i = 0; $i < $rows; $i++) {
            $type = $i % 3 === 0 ? 2 : 1;
            $amount = (($i * 7919) % 99000) + 100;
            $type === 1 ? $in += $amount : $out += $amount;
            $batch[] = [
                'ulid' => (string) Str::ulid(), 'business_id' => $business->id, 'book_id' => $book->id, 'account_id' => $account->id,
                'type' => $type, 'amount_minor' => $amount, 'currency' => $business->currency, 'base_amount_minor' => $amount,
                'entry_at' => $start->copy()->addMinutes($i * 7)->toDateTimeString(), 'remarks' => 'Row '.$i, 'source' => 'seed',
                'is_transfer' => false, 'created_by' => $user->id, 'updated_by' => $user->id, 'version' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ];

            if (count($batch) === 1000) {
                DB::table('entries')->insert($batch);
                $batch = [];
            }
        }

        $batch !== [] && DB::table('entries')->insert($batch);
        $book->forceFill(['cached_in_minor' => $in, 'cached_out_minor' => $out, 'cached_entries_count' => $rows, 'last_entry_at' => now()])->save();
        $account->forceFill(['cached_balance_minor' => $in - $out])->save();

        return ['business' => $business, 'book' => $book];
    }
}
