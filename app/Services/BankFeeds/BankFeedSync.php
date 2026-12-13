<?php

namespace App\Services\BankFeeds;

use App\Models\BankConnection;
use App\Models\Business;
use App\Models\MoneyAccount;
use App\Services\Reconciliation\ReconciliationService;
use Carbon\CarbonImmutable;

/** Pulls new lines from a bank feed into a bank statement (never into entries). Duplicate lines are dropped by the statement importer. */
class BankFeedSync
{
    public function __construct(private readonly ReconciliationService $reconciliation) {}

    public static function providerFor(string $name): ?BankFeedProvider
    {
        $class = config("bank_feeds.providers.$name");

        return is_string($class) && is_a($class, BankFeedProvider::class, true) ? app($class) : null;
    }

    /** @return array{imported: int, duplicates: int}|null null when there was nothing new to fetch */
    public function sync(BankConnection $c): ?array
    {
        $provider = self::providerFor($c->provider);
        $business = Business::query()->findOrFail($c->business_id);
        $account = MoneyAccount::query()->forBusiness($business)->findOrFail($c->money_account_id);

        if ($provider === null || $c->status !== 'active') {
            return null;
        }

        $to = CarbonImmutable::today($business->timezone);
        $from = $c->last_synced_at !== null ? CarbonImmutable::instance($c->last_synced_at)->setTimezone($business->timezone)->startOfDay() : $to->subDays((int) config('bank_feeds.first_sync_days', 30));

        try {
            $r = $provider->fetch($c, $from, $to);
        } catch (BankFeedFailed $e) {
            $c->update(['status' => $e->consentExpired ? 'expired' : 'error', 'last_error' => mb_substr($e->getMessage(), 0, 200)]);

            return null;
        }

        $result = ['imported' => 0, 'duplicates' => 0];

        if ($r['lines'] !== []) {
            $out = $this->reconciliation->createStatement($business, $business->owner, $account, [
                'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(),
                'opening_balance' => $r['opening_balance'], 'closing_balance' => $r['closing_balance'], 'lines' => $r['lines'],
            ], 'feed');
            $result = ['imported' => $out['imported'], 'duplicates' => $out['duplicates']];
        }

        $c->update(['last_synced_at' => now(), 'last_error' => null, 'status' => 'active']);

        return $result;
    }
}
