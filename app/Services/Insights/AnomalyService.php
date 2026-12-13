<?php

namespace App\Services\Insights;

use App\Enums\BusinessRole;
use App\Enums\EntryType;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\InsightAlert;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\User;
use App\Notifications\BusinessNoticeNotification;
use App\Services\Cashbooks\MoneyAccountService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Rule-based anomaly detectors (docs §21.7). Each finding has a fingerprint, so the same thing never alerts twice and a
 * dismissed alert stays dismissed. Detectors only look at entries created recently (the nightly scan) plus current balances.
 *
 * @phpstan-type Finding array{type: string, severity: string, title: string, key: string, entries?: list<string>, evidence?: array<string, mixed>}
 */
class AnomalyService
{
    public function __construct(private readonly MoneyAccountService $accounts) {}

    /** @var list<InsightAlert> alerts raised since the last notify() */
    private array $fresh = [];

    /** @return int number of new alerts */
    public function scan(Business $business, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $since = $now->subDays((int) config('insights.anomalies.lookback_days', 2));
        $recent = Entry::query()->forBusiness($business)->where('created_at', '>=', $since)->orderBy('id')->get();
        $new = 0;

        foreach ([
            fn () => $this->duplicates($business, $recent),
            fn () => $this->unusualSpend($business, $recent),
            fn () => $this->largeCashOut($business, $recent),
            fn () => $this->afterHoursBulk($business, $recent),
            fn () => $this->fxOutliers($business, $recent),
            fn () => $this->roundNumbers($business, $recent),
            fn () => $this->negativeBalances($business, $now),
            fn () => $this->missingRecurring($business, $now),
        ] as $detector) {
            foreach ($detector() as $finding) {
                $new += $this->raise($business, $finding) ? 1 : 0;
            }
        }

        $this->notify($business);

        return $new;
    }

    /**
     * Cheap checks for one entry that was just saved (duplicate, unusual spend, large cash-out, round number, FX outlier).
     *
     * @return int number of new alerts
     */
    public function checkEntry(Business $business, Entry $entry): int
    {
        $one = new Collection([$entry]);
        $new = 0;

        foreach ([fn () => $this->duplicates($business, $one), fn () => $this->unusualSpend($business, $one), fn () => $this->largeCashOut($business, $one), fn () => $this->roundNumbers($business, $one), fn () => $this->fxOutliers($business, $one)] as $detector) {
            foreach ($detector() as $finding) {
                $new += $this->raise($business, $finding) ? 1 : 0;
            }
        }

        $this->notify($business);

        return $new;
    }

    /** One short mail to the owner and admins about what was just raised (warnings and criticals only). */
    private function notify(Business $business): void
    {
        $fresh = array_values(array_filter($this->fresh, fn (InsightAlert $a): bool => $a->severity !== 'info'));
        $this->fresh = [];

        if ($fresh === [] || ! config('insights.notify', true)) {
            return;
        }

        $titles = array_map(fn (InsightAlert $a): string => $a->title, array_slice($fresh, 0, 5));
        $body = count($fresh).' new alert'.(count($fresh) === 1 ? '' : 's').' on '.$business->name.': '.implode('; ', $titles).'. Open Insights to review.';
        $ids = BusinessMember::query()->where('business_id', $business->id)->whereIn('role', [BusinessRole::PRIMARY_ADMIN, BusinessRole::ADMIN])->pluck('user_id');

        foreach (User::query()->whereIn('id', $ids)->get() as $user) {
            $user->notify(new BusinessNoticeNotification('Cashbook alert: '.$business->name, $body));
        }
    }

    /** @param Finding $f */
    private function raise(Business $business, array $f): bool
    {
        $fingerprint = sha1($f['type'].'|'.$f['key']);

        if (InsightAlert::query()->forBusiness($business)->where('fingerprint', $fingerprint)->exists()) {
            return false;
        }

        try {
            InsightAlert::create([
                'business_id' => $business->id, 'type' => $f['type'], 'severity' => $f['severity'], 'title' => mb_substr($f['title'], 0, 200),
                'entry_ids' => $f['entries'] ?? [], 'evidence' => $f['evidence'] ?? [], 'fingerprint' => $fingerprint, 'status' => 'open',
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $this->fresh[] = InsightAlert::query()->forBusiness($business)->where('fingerprint', $fingerprint)->firstOrFail();

        return true;
    }

    /**
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function duplicates(Business $business, Collection $recent): array
    {
        $window = (int) config('insights.anomalies.duplicate_window_days', 3);
        $out = [];

        foreach ($recent as $e) {
            $twins = Entry::query()->forBusiness($business)->where('id', '!=', $e->id)->where('account_id', $e->account_id)->where('type', $e->type->value)
                ->where('amount_minor', $e->amount_minor)->where('is_transfer', false)
                ->whereBetween('entry_at', [$e->entry_at->subDays($window), $e->entry_at->addDays($window)])
                ->where(fn ($q) => $q->when($e->contact_id !== null, fn ($w) => $w->where('contact_id', $e->contact_id))->when($e->contact_id === null, fn ($w) => $w->where('remarks', $e->remarks)))
                ->get();

            if ($twins->isEmpty() || ($e->contact_id === null && blank($e->remarks))) {
                continue;
            }

            $ulids = array_values(array_unique([...$twins->map(fn (Entry $t): string => $t->ulid)->all(), $e->ulid]));
            sort($ulids);
            $out[] = [
                'type' => 'duplicate_entry', 'severity' => 'warning', 'title' => 'Possible duplicate: '.count($ulids).' entries with the same amount',
                'key' => implode(',', $ulids), 'entries' => $ulids, 'evidence' => ['amount_minor' => $e->amount_minor, 'window_days' => $window],
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function unusualSpend(Business $business, Collection $recent): array
    {
        $minHistory = (int) config('insights.anomalies.spend_min_history', 8);
        $z = (float) config('insights.anomalies.spend_z', 3.0);
        $out = [];

        foreach ($recent->where('type', EntryType::CashOut)->whereNotNull('category_id')->where('is_transfer', false) as $e) {
            $history = Entry::query()->forBusiness($business)->where('category_id', $e->category_id)->where('type', EntryType::CashOut->value)->where('id', '!=', $e->id)
                ->where('account_id', $e->account_id)->where('entry_at', '>=', $e->entry_at->subDays(180))->where('entry_at', '<=', $e->entry_at)->pluck('amount_minor')->map(fn ($v): int => (int) $v);

            if ($history->count() < $minHistory) {
                continue;
            }

            $mean = $history->avg();
            $sd = sqrt($history->map(fn (int $v): float => ($v - $mean) ** 2)->sum() / max(1, $history->count() - 1));
            $unusual = $sd > 0 ? $e->amount_minor > $mean + $z * $sd && $e->amount_minor > 1.5 * $mean : $e->amount_minor > 2 * $mean;

            if ($unusual) {
                $out[] = [
                    'type' => 'unusual_spend', 'severity' => 'warning', 'title' => 'Unusually large expense compared with this category\'s history',
                    'key' => $e->ulid, 'entries' => [$e->ulid], 'evidence' => ['amount_minor' => $e->amount_minor, 'typical_minor' => (int) round($mean), 'samples' => $history->count()],
                ];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function largeCashOut(Business $business, Collection $recent): array
    {
        $share = (float) config('insights.anomalies.large_cashout_share', 0.5);
        $min = (int) config('insights.anomalies.large_cashout_min_minor', 10000);
        $out = [];
        $balances = [];

        foreach ($recent->where('type', EntryType::CashOut)->where('is_transfer', false) as $e) {
            if ($e->amount_minor < $min) {
                continue;
            }

            $account = MoneyAccount::query()->find($e->account_id);

            if ($account === null) {
                continue;
            }

            $balances[$account->id] ??= $this->accounts->balance($account)['balance_minor'];
            $before = $balances[$account->id] + $e->amount_minor;

            if ($before > 0 && $e->amount_minor >= $share * $before) {
                $out[] = [
                    'type' => 'large_cash_out', 'severity' => 'info', 'title' => 'A single expense took a large share of the account balance',
                    'key' => $e->ulid, 'entries' => [$e->ulid], 'evidence' => ['amount_minor' => $e->amount_minor, 'balance_before_minor' => $before],
                ];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function afterHoursBulk(Business $business, Collection $recent): array
    {
        $employees = BusinessMember::query()->where('business_id', $business->id)->where('role', BusinessRole::EMPLOYEE)->pluck('user_id')->all();
        [$from, $to] = array_map('intval', (array) config('insights.anomalies.after_hours', [22, 6]));
        $limit = (int) config('insights.anomalies.bulk_entries', 5);
        $groups = [];

        foreach ($recent as $e) {
            if (! in_array($e->created_by, $employees, true)) {
                continue;
            }

            $local = CarbonImmutable::parse($e->created_at)->setTimezone($business->timezone);

            if ($local->hour >= $from || $local->hour < $to || $local->isWeekend()) {
                $groups[$e->created_by.'|'.$local->toDateString()][] = $e;
            }
        }

        $out = [];

        foreach ($groups as $key => $entries) {
            if (count($entries) >= $limit) {
                $out[] = [
                    'type' => 'after_hours_bulk', 'severity' => 'warning', 'title' => count($entries).' entries added after hours or on a weekend by one team member',
                    'key' => $key, 'entries' => array_map(fn (Entry $e): string => $e->ulid, array_slice($entries, 0, 50)), 'evidence' => ['count' => count($entries)],
                ];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function fxOutliers(Business $business, Collection $recent): array
    {
        $dev = (float) config('insights.anomalies.fx_deviation', 0.2);
        $out = [];

        foreach ($recent->whereNotNull('fx_rate') as $e) {
            $others = Entry::query()->forBusiness($business)->where('id', '!=', $e->id)->where('currency', $e->currency)->whereNotNull('fx_rate')
                ->orderByDesc('id')->limit(20)->pluck('fx_rate')->map(fn ($v): float => (float) $v)->sort()->values();

            if ($others->count() < 5 || (float) $e->fx_rate <= 0) {
                continue;
            }

            $median = $others[intdiv($others->count(), 2)];

            if ($median > 0 && abs((float) $e->fx_rate - $median) / $median > $dev) {
                $out[] = [
                    'type' => 'fx_rate_outlier', 'severity' => 'warning', 'title' => 'The exchange rate on this entry differs a lot from recent entries',
                    'key' => $e->ulid, 'entries' => [$e->ulid], 'evidence' => ['rate' => (string) $e->fx_rate, 'recent_median' => round($median, 6)],
                ];
            }
        }

        return $out;
    }

    /**
     * Round-number cash-outs: several large payments that are exact multiples of a round figure within a month are a common
     * sign of estimated or invented amounts.
     *
     * @param  Collection<int, Entry>  $recent
     * @return list<Finding>
     */
    private function roundNumbers(Business $business, Collection $recent): array
    {
        $unit = (int) config('insights.anomalies.round_unit_minor', 100000);
        $min = (int) config('insights.anomalies.round_min_minor', 100000);
        $count = (int) config('insights.anomalies.round_count', 3);
        $out = [];

        foreach ($recent->where('type', EntryType::CashOut)->where('is_transfer', false) as $e) {
            if ($e->amount_minor < $min || $e->amount_minor % $unit !== 0) {
                continue;
            }

            $round = Entry::query()->forBusiness($business)->where('account_id', $e->account_id)->where('type', EntryType::CashOut->value)->where('is_transfer', false)
                ->where('amount_minor', '>=', $min)->whereRaw('amount_minor % ? = 0', [$unit])
                ->whereBetween('entry_at', [$e->entry_at->subDays(30), $e->entry_at->addDays(30)])->orderBy('id')->pluck('ulid')->all();

            if (count($round) >= $count) {
                $out[] = [
                    'type' => 'round_numbers', 'severity' => 'info', 'title' => count($round).' large round-number payments within a month',
                    'key' => $e->account_id.'|'.$e->entry_at->format('Y-m'), 'entries' => array_values(array_map('strval', array_slice($round, 0, 50))), 'evidence' => ['unit_minor' => $unit, 'count' => count($round)],
                ];
            }
        }

        return $out;
    }

    /** @return list<Finding> */
    private function negativeBalances(Business $business, CarbonImmutable $now): array
    {
        $out = [];

        foreach (MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->get() as $account) {
            $balance = $this->accounts->balance($account)['balance_minor'];

            if ($balance < 0) {
                $out[] = [
                    'type' => 'negative_balance', 'severity' => 'critical', 'title' => "{$account->name} has a negative balance",
                    'key' => $account->ulid.'|'.$now->format('o-W'), 'evidence' => ['account' => $account->ulid, 'balance_minor' => $balance],
                ];
            } else {
                // The account recovered: close this week's alert and any earlier open ones for it.
                InsightAlert::query()->forBusiness($business)->where('type', 'negative_balance')->where('status', 'open')->where('title', "{$account->name} has a negative balance")->update(['status' => 'resolved']);
            }
        }

        return $out;
    }

    /** @return list<Finding> */
    private function missingRecurring(Business $business, CarbonImmutable $now): array
    {
        $days = (int) config('insights.anomalies.overdue_recurring_days', 3);
        $cut = $now->setTimezone($business->timezone)->subDays($days)->toDateString();
        $out = [];

        foreach (RecurringRule::query()->forBusiness($business)->where('status', 'active')->whereDate('next_run_on', '<', $cut)->get() as $rule) {
            $out[] = [
                'type' => 'recurring_overdue', 'severity' => 'warning', 'title' => "Recurring rule \"{$rule->name}\" has not run since {$rule->next_run_on?->toDateString()}",
                'key' => $rule->ulid.'|'.$rule->next_run_on?->toDateString(), 'evidence' => ['rule' => $rule->ulid, 'due' => $rule->next_run_on?->toDateString()],
            ];
        }

        $failed = RecurringOccurrence::query()->where('business_id', $business->id)->whereIn('status', ['failed', 'pending'])->whereDate('occurrence_date', '<', $cut)->get();
        $names = RecurringRule::query()->whereIn('id', $failed->pluck('rule_id'))->pluck('name', 'id');

        foreach ($failed as $o) {
            $out[] = [
                'type' => 'recurring_missed', 'severity' => 'warning', 'title' => "Recurring \"{$names[$o->rule_id]}\" for {$o->occurrence_date->toDateString()} was ".($o->status === 'failed' ? 'not posted' : 'never approved'),
                'key' => (string) $o->id, 'evidence' => ['occurrence' => $o->id, 'status' => $o->status, 'error' => $o->error],
            ];
        }

        return $out;
    }
}
