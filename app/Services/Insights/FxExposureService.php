<?php

namespace App\Services\Insights;

use App\Models\Business;
use App\Models\BusinessFxOverride;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Services\Cashbooks\MoneyAccountService;
use App\Services\Fx\FxRateUnavailable;
use App\Services\FxService;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Foreign-currency views in the business's base currency: today's rate (the business's own override first, then the
 * platform rate), the unrealised exchange gain/loss on foreign accounts, and a forecast summed over all accounts.
 */
class FxExposureService
{
    public function __construct(private readonly FxService $fx, private readonly MoneyAccountService $accounts, private readonly ForecastService $forecast) {}

    /** @return numeric-string */
    public function rate(Business $business, string $from, ?CarbonImmutable $date = null): string
    {
        if ($from === $business->currency) {
            return '1';
        }

        return BusinessFxOverride::rateFor($business, $from, $business->currency) ?? $this->fx->rate($from, $business->currency, $date);
    }

    /**
     * Unrealised gain or loss per foreign account: what the net movement of the account is worth at today's rate, minus what
     * it was booked at when the entries were made. The opening balance is excluded (it has no booked rate).
     *
     * @return array<string, mixed>
     */
    public function unrealised(Business $business): array
    {
        $base = Currency::of($business->currency);
        $rows = [];
        $total = 0;
        $skipped = [];

        foreach (MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('currency', '!=', $business->currency)->orderBy('id')->get() as $account) {
            $sum = Entry::query()->forBusiness($business)->where('account_id', $account->id)->toBase()->selectRaw(
                'coalesce(sum(case when type = 1 then amount_minor else -amount_minor end), 0) as net,'
                .' coalesce(sum(case when type = 1 then base_amount_minor else -base_amount_minor end), 0) as booked'
            )->first();

            try {
                $rate = $this->rate($business, $account->currency);
            } catch (FxRateUnavailable) {
                $skipped[] = $account->ulid;

                continue;
            }

            $net = (int) ($sum->net ?? 0);
            $booked = (int) ($sum->booked ?? 0);
            $now = $this->fx->convertAtRate(Money::of($net, $account->currency), $base, $rate)['money']->amountMinor;
            $gain = $now - $booked;
            $total += $gain;
            $rows[] = [
                'account_id' => $account->ulid, 'name' => $account->name, 'currency' => $account->currency, 'rate' => $rate,
                'foreign_balance' => $this->accounts->balance($account)['balance_minor'],
                'booked_base' => $this->money($booked, $base), 'current_base' => $this->money($now, $base), 'unrealised' => $this->money($gain, $base),
            ];
        }

        return ['base_currency' => $base->code, 'as_of' => CarbonImmutable::today($business->timezone)->toDateString(), 'accounts' => $rows, 'total' => $this->money($total, $base), 'skipped_accounts' => $skipped];
    }

    /**
     * Every active account's forecast, converted at today's rate and added up per day.
     *
     * @return array<string, mixed>
     */
    public function consolidated(Business $business, int $days): array
    {
        $base = Currency::of($business->currency);
        /** @var array<string, array{projected: int, low: int, high: int}> $totals */
        $totals = [];
        $opening = 0;
        $skipped = [];
        $asOf = null;

        foreach (MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->orderBy('id')->get() as $account) {
            try {
                $rate = $this->rate($business, $account->currency);
            } catch (FxRateUnavailable) {
                $skipped[] = $account->ulid;

                continue;
            }

            $f = $this->forecast->forecast($business, $account, $days);
            $asOf = $f['as_of'];
            $conv = fn (int $minor): int => $this->fx->convertAtRate(Money::of($minor, $account->currency), $base, $rate)['money']->amountMinor;
            $opening += $conv((int) $f['opening']['minor']);

            foreach ($f['series'] as $p) {
                $t = $totals[$p['date']] ?? ['projected' => 0, 'low' => 0, 'high' => 0];
                $t['projected'] += $conv((int) $p['projected']['minor']);
                $t['low'] += $conv((int) $p['low']['minor']);
                $t['high'] += $conv((int) $p['high']['minor']);
                $totals[$p['date']] = $t;
            }
        }

        $series = [];
        $negativeOn = null;

        foreach ($totals as $date => $t) {
            $series[] = ['date' => $date, 'projected' => $this->money($t['projected'], $base), 'low' => $this->money($t['low'], $base), 'high' => $this->money($t['high'], $base)];
            if ($negativeOn === null && $t['projected'] < 0) {
                $negativeOn = $date;
            }
        }

        return [
            'currency' => $base->code, 'as_of' => $asOf, 'days' => $days, 'opening' => $this->money($opening, $base), 'series' => $series,
            'negative_on' => $negativeOn, 'skipped_accounts' => $skipped,
            'assumptions' => ['method' => 'sum of per-account forecasts converted at today\'s rate', 'rates' => 'business override, then platform rate'],
        ];
    }

    /** @return array{minor: int, amount: string, currency: string} */
    private function money(int $minor, Currency $currency): array
    {
        return ['minor' => $minor, 'amount' => (new Money($minor, $currency))->toDecimalString(), 'currency' => $currency->code];
    }
}
