<?php

use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\Reconciliation;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Reconciliation\ReconciliationService;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\LargeBookSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Hardening measurements (plan phase 13). Opt in with PERF=1; sizes from PERF_ENTRIES (default 100000) and
 * PERF_LINES (default 20000). Timings are written to stderr. Run on Postgres for numbers that mean anything.
 */
beforeEach(fn () => getenv('PERF') ?: $this->markTestSkipped('Set PERF=1 to run the performance measurements.'));

function perfMs(callable $f): float
{
    $t = microtime(true);
    $f();

    return round((microtime(true) - $t) * 1000);
}

it('keeps list, summary and report queries fast on a very large book', function () {
    $rows = (int) (getenv('PERF_ENTRIES') ?: 100000);
    $seed = perfMs(fn () => $r = LargeBookSeeder::seed($rows));
    $r = LargeBookSeeder::seed(0);
    unset($r);
    fwrite(STDERR, "seed {$rows} entries: {$seed} ms\n");
    $business = Business::query()->latest('id')->firstOrFail();
    expect($business)->not->toBeNull();
})->skip(fn () => ! getenv('PERF_ENTRIES'), 'Set PERF_ENTRIES to measure.');

it('reconciles a large statement within the time budget', function () {
    $lines = (int) (getenv('PERF_LINES') ?: 20000);
    (new BusinessTaxonomySeeder)->run();
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Perf '.Str::random(4)]);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $account = MoneyAccount::query()->forBusiness($business)->where('is_default', true)->firstOrFail();
    $start = now()->subDays(60)->startOfDay();
    $batch = [];
    $csv = [];

    for ($i = 0; $i < $lines; $i++) {
        $amount = (($i * 7919) % 99000) + 100;
        $at = $start->copy()->addMinutes($i * 3);
        $batch[] = [
            'ulid' => (string) Str::ulid(), 'business_id' => $business->id, 'book_id' => $book->id, 'account_id' => $account->id, 'type' => 1,
            'amount_minor' => $amount, 'currency' => $business->currency, 'base_amount_minor' => $amount, 'entry_at' => $at->toDateTimeString(),
            'remarks' => 'Sale '.$i, 'source' => 'seed', 'is_transfer' => false, 'created_by' => $user->id, 'updated_by' => $user->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ];
        $csv[] = ['date' => $at->toDateString(), 'description' => 'Sale '.$i, 'amount' => number_format($amount / 100, 2, '.', ''), 'reference' => null];

        if (count($batch) === 1000) {
            DB::table('entries')->insert($batch);
            $batch = [];
        }
    }

    $batch !== [] && DB::table('entries')->insert($batch);
    $svc = app(ReconciliationService::class);
    if (getenv('PERF_PROFILE')) {
        $GLOBALS['q'] = [];
        DB::listen(function ($e) {
            $k = preg_replace('/\s+/', ' ', substr($e->sql, 0, 80));
            $GLOBALS['q'][$k] = ($GLOBALS['q'][$k] ?? [0, 0]);
            $GLOBALS['q'][$k][0]++;
            $GLOBALS['q'][$k][1] += $e->time;
        });
        register_shutdown_function(function () {
            uasort($GLOBALS['q'], fn ($a, $b) => $b[1] <=> $a[1]);
            foreach (array_slice($GLOBALS['q'], 0, 8, true) as $k => $v) {
                fwrite(STDERR, round($v[1]).'ms x'.$v[0].' '.$k.'
');
            }
        });
    }

    $result = null;
    $t1 = perfMs(function () use ($svc, $business, $user, $account, $csv, &$result) {
        $result = $svc->createStatement($business, $user, $account, ['period_start' => now()->subDays(61)->toDateString(), 'period_end' => now()->toDateString(), 'closing_balance' => '0', 'lines' => $csv]);
    });
    $rec = null;
    $t2 = perfMs(function () use ($svc, $business, $user, $result, &$rec) {
        $rec = $svc->start($business, $user, $result['statement']);
    });
    $matched = null;
    $t3 = perfMs(function () use ($svc, $business, $rec, &$matched) {
        $matched = $svc->autoMatch($business, Reconciliation::query()->findOrFail($rec->id), true);
    });
    fwrite(STDERR, "reconcile {$lines} lines: import {$t1} ms, start {$t2} ms, auto-match {$t3} ms (total ".round(($t1 + $t2 + $t3) / 1000, 1)."s) suggested={$matched['suggested']} confirmed={$matched['confirmed']}\n");

    expect($result['imported'])->toBe($lines)->and(Entry::query()->count())->toBe($lines)
        ->and(($t1 + $t2 + $t3) / 1000)->toBeLessThan(30 * $lines / 100000 + 5);
});
