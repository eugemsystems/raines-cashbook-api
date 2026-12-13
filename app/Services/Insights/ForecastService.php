<?php

namespace App\Services\Insights;

use App\Enums\EntryType;
use App\Models\Business;
use App\Models\Entry;
use App\Models\ForecastSnapshot;
use App\Models\MoneyAccount;
use App\Models\RecurringRule;
use App\Services\Cashbooks\MoneyAccountService;
use App\Services\Recurring\RecurringService;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Deterministic cash-flow forecast for one money account (docs §21.7): today's balance, plus the scheduled items
 * (recurring rules), plus a statistical projection of the unscheduled remainder (day-of-week average of the trailing
 * history, with a minimum-history guard). The band is an 80 % interval on the unscheduled part only. No model is involved.
 */
class ForecastService
{
    private const Z80 = 1.2816;

    public function __construct(
        private readonly MoneyAccountService $accounts,
        private readonly RecurringService $recurring,
        private readonly AmountParser $parser,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forecast(Business $business, MoneyAccount $account, int $days = 90): array
    {
        $days = max(1, min(366, $days));
        $currency = Currency::of($account->currency);
        $today = CarbonImmutable::today($business->timezone);
        $opening = $this->accounts->balance($account)['balance_minor'];

        $scheduled = $this->scheduled($business, $account, $currency, $today, $days);
        $byDate = [];

        foreach ($scheduled['items'] as $item) {
            $byDate[$item['date']] = ($byDate[$item['date']] ?? 0) + $item['minor'];
        }

        $stats = $this->statistics($business, $account, $today);
        $series = [];
        $balance = $opening;
        $varianceSum = 0.0;
        $negativeOn = null;
        $lowest = ['date' => $today->toDateString(), 'minor' => $opening];

        for ($i = 1; $i <= $days; $i++) {
            $day = $today->addDays($i);
            $key = $day->toDateString();
            $mean = $stats['sufficient'] ? ($stats['by_weekday'][$day->dayOfWeekIso] ?? $stats['mean']) : 0.0;
            $balance += ($byDate[$key] ?? 0) + (int) round($mean);
            $varianceSum += $stats['sufficient'] ? $stats['sd'] ** 2 : 0.0;
            $band = (int) round(self::Z80 * sqrt($varianceSum));
            $series[] = ['date' => $key, 'projected' => $balance, 'low' => $balance - $band, 'high' => $balance + $band];

            if ($negativeOn === null && $balance < 0) {
                $negativeOn = $key;
            }

            if ($balance < $lowest['minor']) {
                $lowest = ['date' => $key, 'minor' => $balance];
            }
        }

        $checkpoints = [];

        foreach ([30, 60, 90] as $d) {
            if ($d <= $days) {
                $p = $series[$d - 1];
                $checkpoints[] = ['days' => $d] + $this->moneyPoint($p, $currency);
            }
        }

        $worstNegative = null;

        foreach ($series as $p) {
            if ($p['low'] < 0) {
                $worstNegative = $p['date'];

                break;
            }
        }

        return [
            'account_id' => $account->ulid, 'currency' => $account->currency, 'as_of' => $today->toDateString(), 'days' => $days,
            'opening' => $this->money($opening, $currency),
            'series' => array_map(fn (array $p): array => $this->moneyPoint($p, $currency), $series),
            'checkpoints' => $checkpoints,
            'lowest' => ['date' => $lowest['date']] + $this->money($lowest['minor'], $currency),
            'negative_on' => $negativeOn, // projected balance falls below zero
            'at_risk_on' => $worstNegative, // the low end of the band falls below zero
            'runway_days' => $negativeOn === null ? null : (int) $today->diffInDays(CarbonImmutable::parse($negativeOn)),
            'scheduled' => array_map(fn (array $i): array => ['date' => $i['date'], 'rule' => $i['rule'], 'name' => $i['name']] + ['amount' => $this->money($i['minor'], $currency)], array_slice($scheduled['items'], 0, 200)),
            'assumptions' => [
                'method' => 'balance + scheduled recurring items + day-of-week average of unscheduled history',
                'history' => $stats['sufficient'] ? 'sufficient' : 'insufficient',
                'history_days' => $stats['days'], 'history_entries' => $stats['entries'],
                'daily_mean' => $this->money((int) round($stats['mean']), $currency), 'daily_sd' => $this->money((int) round($stats['sd']), $currency),
                'skipped_rules' => $scheduled['skipped'],
            ],
        ];
    }

    /** Stores the 30/60/90-day projections for every active account of the business. */
    public function snapshot(Business $business): int
    {
        $count = 0;

        foreach (MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->get() as $account) {
            $f = $this->forecast($business, $account, 90);

            foreach ($f['series'] as $i => $p) {
                if (! in_array($i + 1, [30, 60, 90], true)) {
                    continue;
                }

                $snap = ForecastSnapshot::query()->where('money_account_id', $account->id)->whereDate('made_on', $f['as_of'])->whereDate('target_date', $p['date'])->first()
                    ?? new ForecastSnapshot(['money_account_id' => $account->id, 'made_on' => $f['as_of'], 'target_date' => $p['date']]);
                $snap->forceFill(['business_id' => $business->id, 'projected_minor' => $p['projected']['minor'], 'low_minor' => $p['low']['minor'], 'high_minor' => $p['high']['minor']])->save();
                $count++;
            }
        }

        return $count;
    }

    /** Fills in the real balance for snapshots whose target day has passed. */
    public function settle(Business $business): int
    {
        $count = 0;
        $today = CarbonImmutable::today($business->timezone);

        foreach (ForecastSnapshot::query()->forBusiness($business)->whereNull('actual_minor')->whereDate('target_date', '<', $today->toDateString())->get() as $s) {
            $account = MoneyAccount::query()->find($s->money_account_id);

            if ($account === null) {
                continue;
            }

            $end = CarbonImmutable::parse($s->target_date->toDateString(), $business->timezone)->endOfDay()->utc();
            $net = (int) Entry::query()->forBusiness($business)->where('account_id', $account->id)->where('entry_at', '<=', $end)
                ->selectRaw('coalesce(sum(case when type = ? then amount_minor else -amount_minor end), 0) as s', [EntryType::CashIn->value])->value('s');
            $s->update(['actual_minor' => $account->opening_balance_minor + $net]);
            $count++;
        }

        return $count;
    }

    /**
     * How close past projections were.
     *
     * @return array{samples: int, mean_abs_error_pct: float|null, within_band_pct: float|null, by_horizon: array<int, array{samples: int, mean_abs_error_pct: float|null}>}
     */
    public function accuracy(Business $business, ?MoneyAccount $account = null): array
    {
        $rows = ForecastSnapshot::query()->forBusiness($business)->whereNotNull('actual_minor')->when($account !== null, fn ($q) => $q->where('money_account_id', $account?->id))->get();
        $errors = [];
        $inside = 0;
        $byHorizon = [];

        foreach ($rows as $r) {
            $err = abs($r->projected_minor - (int) $r->actual_minor) / max(1, abs((int) $r->actual_minor), abs($r->projected_minor));
            $errors[] = $err;
            $inside += ((int) $r->actual_minor >= $r->low_minor && (int) $r->actual_minor <= $r->high_minor) ? 1 : 0;
            $h = (int) $r->made_on->diffInDays($r->target_date);
            $byHorizon[$h][] = $err;
        }

        ksort($byHorizon);

        return [
            'samples' => count($errors),
            'mean_abs_error_pct' => $errors === [] ? null : round(array_sum($errors) / count($errors) * 100, 1),
            'within_band_pct' => $errors === [] ? null : round($inside / count($errors) * 100, 1),
            'by_horizon' => array_map(fn (array $e): array => ['samples' => count($e), 'mean_abs_error_pct' => round(array_sum($e) / count($e) * 100, 1)], $byHorizon),
        ];
    }

    /**
     * @return array{items: list<array{date: string, minor: int, rule: string, name: string}>, skipped: list<string>}
     */
    private function scheduled(Business $business, MoneyAccount $account, Currency $currency, CarbonImmutable $today, int $days): array
    {
        $items = [];
        $skipped = [];
        $to = $today->addDays($days);

        foreach (RecurringRule::query()->forBusiness($business)->where('status', 'active')->get() as $rule) {
            $t = $rule->template;
            $minor = null;

            if ($rule->kind === 'entry') {
                $target = blank($t['account_id'] ?? null) ? MoneyAccount::query()->forBusiness($business)->where('is_default', true)->value('ulid') : $t['account_id'];

                if ($target !== $account->ulid) {
                    continue;
                }

                $amount = $this->parse((string) ($t['amount'] ?? ''), $currency);
                $minor = $amount === null ? null : (($t['type'] ?? 'out') === 'in' ? $amount : -$amount);
            } else {
                $from = $t['from_account_id'] ?? null;
                $toAcc = $t['to_account_id'] ?? null;

                if ($from !== $account->ulid && $toAcc !== $account->ulid) {
                    continue;
                }

                if (blank($t['amount'] ?? null)) {
                    $skipped[] = $rule->name; // a sweep: the amount depends on the balance on the day

                    continue;
                }

                $received = $from === $account->ulid ? ($this->parse((string) $t['amount'], $currency) ?? 0) + ($this->parse((string) ($t['fee'] ?? '0'), $currency) ?? 0) : $this->parse((string) ($t['amount_to'] ?? $t['amount']), $currency);

                if ($toAcc === $account->ulid && $from !== $account->ulid && blank($t['amount_to'] ?? null)) {
                    $source = MoneyAccount::query()->forBusiness($business)->where('ulid', $from)->first();

                    if ($source === null || $source->currency !== $account->currency) {
                        $skipped[] = $rule->name; // cross-currency receipt with no stated amount

                        continue;
                    }
                }

                $minor = $received === null ? null : ($from === $account->ulid ? -$received : $received);
            }

            if ($minor === null || $minor === 0) {
                $skipped[] = $rule->name;

                continue;
            }

            foreach ($this->recurring->datesUntil($rule, $to) as $d) {
                if ($d->gt($today)) {
                    $items[] = ['date' => $d->toDateString(), 'minor' => $minor, 'rule' => $rule->ulid, 'name' => $rule->name];
                }
            }
        }

        usort($items, fn (array $a, array $b): int => [$a['date'], $a['rule']] <=> [$b['date'], $b['rule']]);

        return ['items' => $items, 'skipped' => array_values(array_unique($skipped))];
    }

    /**
     * Daily net (in minus out) of the unscheduled history: transfers and recurring-generated entries are left out.
     *
     * @return array{sufficient: bool, mean: float, sd: float, by_weekday: array<int, float>, days: int, entries: int}
     */
    private function statistics(Business $business, MoneyAccount $account, CarbonImmutable $today): array
    {
        $window = (int) config('insights.history_days', 180);
        $from = $today->subDays($window)->startOfDay()->utc();

        $rows = Entry::query()->forBusiness($business)->where('account_id', $account->id)->where('is_transfer', false)->whereNull('recurring_rule_id')
            ->where('entry_at', '>=', $from)->where('entry_at', '<', $today->startOfDay()->utc())->get(['type', 'amount_minor', 'entry_at']);

        $none = ['sufficient' => false, 'mean' => 0.0, 'sd' => 0.0, 'by_weekday' => [], 'days' => 0, 'entries' => $rows->count()];

        if ($rows->isEmpty()) {
            return $none;
        }

        $first = CarbonImmutable::parse($rows->min('entry_at'))->setTimezone($business->timezone)->startOfDay();
        $span = (int) $first->diffInDays($today);
        $none['days'] = $span;

        if ($span < (int) config('insights.min_history_days', 28) || $rows->count() < (int) config('insights.min_entries', 10)) {
            return $none;
        }

        $net = [];

        foreach ($rows as $r) {
            $k = CarbonImmutable::parse($r->entry_at)->setTimezone($business->timezone)->toDateString();
            $net[$k] = ($net[$k] ?? 0) + ($r->type === EntryType::CashIn ? $r->amount_minor : -$r->amount_minor);
        }

        $daily = [];
        $weekday = [];

        for ($d = $first; $d->lt($today); $d = $d->addDay()) {
            $v = (float) ($net[$d->toDateString()] ?? 0);
            $daily[] = $v;
            $weekday[$d->dayOfWeekIso][] = $v;
        }

        $mean = array_sum($daily) / count($daily);
        $var = array_sum(array_map(fn (float $v): float => ($v - $mean) ** 2, $daily)) / max(1, count($daily) - 1);
        $by = [];

        foreach ($weekday as $dow => $vals) {
            $by[$dow] = count($vals) >= 4 ? array_sum($vals) / count($vals) : $mean; // too few samples: fall back to the overall mean
        }

        return ['sufficient' => true, 'mean' => $mean, 'sd' => sqrt($var), 'by_weekday' => $by, 'days' => $span, 'entries' => $rows->count()];
    }

    private function parse(string $amount, Currency $currency): ?int
    {
        try {
            return $this->parser->parse($amount, $currency);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{minor: int, amount: string, currency: string} */
    private function money(int $minor, Currency $currency): array
    {
        return ['minor' => $minor, 'amount' => (new Money($minor, $currency))->toDecimalString(), 'currency' => $currency->code];
    }

    /**
     * @param  array{date: string, projected: int, low: int, high: int}  $p
     * @return array<string, mixed>
     */
    private function moneyPoint(array $p, Currency $currency): array
    {
        return ['date' => $p['date'], 'projected' => $this->money($p['projected'], $currency), 'low' => $this->money($p['low'], $currency), 'high' => $this->money($p['high'], $currency)];
    }
}
