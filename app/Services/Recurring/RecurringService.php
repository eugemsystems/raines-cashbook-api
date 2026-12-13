<?php

namespace App\Services\Recurring;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\MoneyAccountService;
use App\Services\Cashbooks\TransferService;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Recurring entries and transfers. Occurrences are idempotent per (rule, date): the unique index makes a second
 * runner (or a retry) a no-op. A failed post is recorded on its occurrence and never blocks the next date.
 */
class RecurringService
{
    public function __construct(
        private readonly RecurrenceCalculator $calendar,
        private readonly EntryService $entries,
        private readonly TransferService $transfers,
        private readonly AuditLogService $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(Business $business, User $actor, Book $book, array $data, ?string $ip = null): RecurringRule
    {
        $rule = new RecurringRule($this->columns($data));
        $rule->business_id = $business->id;
        $rule->book_id = $book->id;
        $rule->created_by = $actor->id;
        $rule->status = 'active';
        $rule->next_run_on = $this->calendar->first($rule);
        $this->settle($rule);
        $rule->save();
        $this->audit->record('recurring.created', $actor, $business, ['rule' => $rule->ulid], $ip);

        return $rule;
    }

    /** @param array<string, mixed> $data */
    public function update(Business $business, User $actor, RecurringRule $rule, array $data, ?string $ip = null): RecurringRule
    {
        $rule->fill($this->columns($data + $rule->only(['name', 'kind', 'template', 'frequency', 'interval', 'by_weekday', 'by_monthday', 'starts_on', 'ends_on', 'max_occurrences', 'auto_post', 'catch_up'])));

        if ($rule->isDirty(['frequency', 'interval', 'by_weekday', 'by_monthday', 'starts_on']) && $rule->status !== 'ended') {
            $today = CarbonImmutable::today($business->timezone);
            $first = $this->calendar->first($rule);
            $next = $first;

            for ($guard = 0; $guard < 5000 && $next->lt($today) && $rule->occurrences_count === 0; $guard++) {
                $next = $this->calendar->next($rule, $next);
            }

            $rule->next_run_on = $rule->occurrences_count === 0 ? $next : $this->calendar->next($rule, $this->lastDate($rule) ?? $first);
        }

        $this->settle($rule);
        $rule->save();
        $this->audit->record('recurring.updated', $actor, $business, ['rule' => $rule->ulid], $ip);

        return $rule;
    }

    public function pause(RecurringRule $rule, bool $paused): RecurringRule
    {
        if ($rule->status === 'ended') {
            throw new BusinessRuleException('recurring_ended', 'This rule has ended.');
        }

        $rule->status = $paused ? 'paused' : 'active';
        $rule->save();

        return $rule;
    }

    /** Runs every due rule; returns the number of occurrences created. */
    public function runDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $created = 0;

        RecurringRule::query()->where('status', 'active')->whereNotNull('next_run_on')->where('next_run_on', '<=', $now->addDay()->toDateString())
            ->orderBy('id')->chunkById(100, function ($rules) use (&$created, $now): void {
                foreach ($rules as $rule) {
                    $business = Business::query()->find($rule->business_id);

                    if ($business === null) {
                        continue;
                    }

                    try {
                        $created += $this->run($rule, $business, $now->setTimezone($business->timezone)->startOfDay());
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });

        return $created;
    }

    /** Creates the occurrences due on or before `$today` (the business's local date). */
    public function run(RecurringRule $rule, Business $business, CarbonImmutable $today): int
    {
        return DB::transaction(function () use ($rule, $business, $today): int {
            $rule = RecurringRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();

            if ($rule->status !== 'active' || $rule->next_run_on === null || $rule->next_run_on->gt($today)) {
                return 0;
            }

            $limit = $rule->max_occurrences === null ? 400 : max(0, $rule->max_occurrences - $rule->occurrences_count);
            $dates = $this->due($rule, $today, $limit);
            $created = 0;

            foreach ($dates as $i => $date) {
                $isLast = $i === count($dates) - 1;
                $skip = $rule->catch_up === 'skip' ? ! $date->equalTo($today) : ($rule->catch_up === 'post_latest' && ! $isLast);
                $created += $this->occur($rule, $business, $date, $skip) === null ? 0 : 1;
                $rule->occurrences_count++;
            }

            if ($dates !== []) {
                $rule->last_run_at = now();
                $rule->next_run_on = $this->calendar->next($rule, end($dates));
            }

            $this->settle($rule);
            $rule->save();

            return $created;
        });
    }

    /** Posts the next occurrence now, whatever its date, and moves the schedule on. */
    public function runNow(RecurringRule $rule, Business $business, User $actor): RecurringOccurrence
    {
        return DB::transaction(function () use ($rule, $business, $actor): RecurringOccurrence {
            $rule = RecurringRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();

            if ($rule->status === 'ended' || $rule->next_run_on === null) {
                throw new BusinessRuleException('recurring_ended', 'This rule has ended.');
            }

            $date = CarbonImmutable::parse($rule->next_run_on->toDateString());
            $occurrence = $this->occur($rule, $business, $date, false, $actor, true) ?? throw new BusinessRuleException('recurring_busy', 'That occurrence already exists.');
            $rule->occurrences_count++;
            $rule->last_run_at = now();
            $rule->next_run_on = $this->calendar->next($rule, $date);
            $this->settle($rule);
            $rule->save();

            return $occurrence;
        });
    }

    /** Approves a pending occurrence (auto_post = false rules). */
    public function approve(Business $business, User $actor, RecurringRule $rule, RecurringOccurrence $occurrence): RecurringOccurrence
    {
        return DB::transaction(function () use ($business, $actor, $rule, $occurrence): RecurringOccurrence {
            $occurrence = RecurringOccurrence::query()->whereKey($occurrence->id)->lockForUpdate()->firstOrFail();

            if ($occurrence->status !== 'pending') {
                throw new BusinessRuleException('occurrence_not_pending', 'Only pending occurrences can be approved.');
            }

            $this->post($rule, $business, $occurrence, $actor);

            return $occurrence;
        });
    }

    public function skip(RecurringOccurrence $occurrence): RecurringOccurrence
    {
        return DB::transaction(function () use ($occurrence): RecurringOccurrence {
            $fresh = RecurringOccurrence::query()->whereKey($occurrence->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'pending') {
                throw new BusinessRuleException('occurrence_not_pending', 'Only pending occurrences can be skipped.');
            }

            $fresh->update(['status' => 'skipped']);

            return $fresh;
        });
    }

    /**
     * Upcoming dates (not yet generated) within `$days` days, for the calendar and the forecast.
     *
     * @return list<array{rule: string, name: string, date: string, kind: string, amount: string|null}>
     */
    public function upcoming(Business $business, int $days): array
    {
        $to = CarbonImmutable::today($business->timezone)->addDays($days);
        $out = [];

        foreach (RecurringRule::query()->forBusiness($business)->where('status', 'active')->whereNotNull('next_run_on')->get() as $rule) {
            foreach ($this->datesUntil($rule, $to) as $d) {
                $out[] = ['rule' => $rule->ulid, 'name' => $rule->name, 'date' => $d->toDateString(), 'kind' => $rule->kind, 'amount' => isset($rule->template['amount']) ? (string) $rule->template['amount'] : null];
            }
        }

        usort($out, fn (array $a, array $b): int => [$a['date'], $a['rule']] <=> [$b['date'], $b['rule']]);

        return $out;
    }

    /**
     * The dates a rule will still generate up to `$to` (respecting its end date and occurrence cap).
     *
     * @return list<CarbonImmutable>
     */
    public function datesUntil(RecurringRule $rule, CarbonImmutable $to): array
    {
        if ($rule->next_run_on === null || $rule->status !== 'active') {
            return [];
        }

        $left = $rule->max_occurrences === null ? 400 : max(0, $rule->max_occurrences - $rule->occurrences_count);
        $dates = $this->calendar->between($rule, CarbonImmutable::parse($rule->next_run_on->toDateString()), $to, min($left, 400));

        if ($rule->ends_on !== null) {
            $end = CarbonImmutable::parse($rule->ends_on->toDateString());
            $dates = array_values(array_filter($dates, fn (CarbonImmutable $d): bool => $d->lte($end)));
        }

        return $dates;
    }

    /** @return list<CarbonImmutable> */
    private function due(RecurringRule $rule, CarbonImmutable $today, int $limit): array
    {
        $dates = $this->calendar->between($rule, CarbonImmutable::parse($rule->next_run_on->toDateString()), $today, $limit);

        if ($rule->ends_on !== null) {
            $end = CarbonImmutable::parse($rule->ends_on->toDateString());
            $dates = array_values(array_filter($dates, fn (CarbonImmutable $d): bool => $d->lte($end)));
        }

        return $dates;
    }

    /** Creates the occurrence row (once) and posts it when the rule auto-posts. Returns whether something was created. */
    private function occur(RecurringRule $rule, Business $business, CarbonImmutable $date, bool $skip, ?User $actor = null, bool $returnRow = false): ?RecurringOccurrence
    {
        $existing = RecurringOccurrence::query()->where('rule_id', $rule->id)->whereDate('occurrence_date', $date->toDateString())->first();

        if ($existing === null) {
            try {
                $existing = RecurringOccurrence::create([
                    'rule_id' => $rule->id, 'business_id' => $business->id, 'occurrence_date' => $date->toDateString(),
                    'status' => $skip ? 'skipped' : 'pending',
                ]);
            } catch (UniqueConstraintViolationException) {
                return $returnRow ? RecurringOccurrence::query()->where('rule_id', $rule->id)->whereDate('occurrence_date', $date->toDateString())->firstOrFail() : null;
            }
        } elseif ($existing->status !== 'pending') {
            return $returnRow ? $existing : null;
        }

        if (! $skip && ($rule->auto_post || $actor !== null)) {
            $this->post($rule, $business, $existing, $actor);
        }

        return $returnRow || ! $skip ? $existing : null;
    }

    private function post(RecurringRule $rule, Business $business, RecurringOccurrence $occurrence, ?User $actor): void
    {
        $user = $actor ?? ($rule->created_by === null ? null : User::query()->find($rule->created_by));
        $book = Book::query()->forBusiness($business)->find($rule->book_id);

        try {
            if ($user === null || $book === null) {
                throw new BusinessRuleException('recurring_unavailable', 'The rule\'s creator or book no longer exists.');
            }

            $at = $occurrence->occurrence_date->toDateString().' 12:00:00';

            if ($rule->kind === 'transfer') {
                $template = $rule->template;

                if (isset($template['sweep_above']) && blank($template['amount'] ?? null)) {
                    // "Sweep everything above X": move the surplus of the source account, or nothing when there is none.
                    $surplus = $this->surplus($business, (string) ($template['from_account_id'] ?? ''), (string) $template['sweep_above']);

                    if ($surplus === null) {
                        $occurrence->forceFill(['status' => 'skipped', 'error' => 'Balance is not above the sweep threshold.'])->save();

                        return;
                    }

                    $template['amount'] = $surplus;
                }

                unset($template['sweep_above']);
                $transfer = $this->transfers->create($business, $user, $book, ['occurred_at' => $at] + $template);
                $occurrence->forceFill(['status' => 'posted', 'transfer_id' => $transfer->id, 'error' => null])->save();

                return;
            }

            $template = array_diff_key((array) $rule->template, array_flip(['import_batch_id', 'source', 'entry_at', 'business_id', 'book_id']));
            $entry = $this->entries->create($business, $user, $book, ['entry_at' => $at] + $template, null, 'recurring');
            Entry::query()->whereKey($entry->id)->update(['recurring_rule_id' => $rule->id]);
            $occurrence->forceFill(['status' => 'posted', 'entry_id' => $entry->id, 'error' => null])->save();
        } catch (ValidationException $e) {
            $occurrence->forceFill(['status' => 'failed', 'error' => mb_substr(implode(' ', array_merge(...array_values($e->errors()))), 0, 300)])->save();
        } catch (BusinessRuleException|HttpResponseException|HttpException $e) {
            $occurrence->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
        }
    }

    /** The decimal amount by which the account's balance exceeds `$threshold`, or null when it does not. */
    private function surplus(Business $business, string $accountUlid, string $threshold): ?string
    {
        $account = MoneyAccount::query()->forBusiness($business)->where('ulid', $accountUlid)->first() ?? throw ValidationException::withMessages(['from_account_id' => 'Unknown account.']);
        $currency = Currency::of($account->currency);
        $limit = app(AmountParser::class)->parse($threshold, $currency, true);
        $over = app(MoneyAccountService::class)->balance($account)['balance_minor'] - $limit;

        return $over > 0 ? (new Money($over, $currency))->toDecimalString() : null;
    }

    private function settle(RecurringRule $rule): void
    {
        $done = $rule->next_run_on === null
            || ($rule->max_occurrences !== null && $rule->occurrences_count >= $rule->max_occurrences)
            || ($rule->ends_on !== null && $rule->next_run_on->gt($rule->ends_on));

        if ($done && $rule->status !== 'ended') {
            $rule->status = 'ended';
            $rule->next_run_on = null;
        }
    }

    private function lastDate(RecurringRule $rule): ?CarbonImmutable
    {
        $d = RecurringOccurrence::query()->where('rule_id', $rule->id)->max('occurrence_date');

        return $d === null ? null : CarbonImmutable::parse((string) $d);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        return array_intersect_key($data, array_flip(['name', 'kind', 'template', 'frequency', 'interval', 'by_weekday', 'by_monthday', 'starts_on', 'ends_on', 'max_occurrences', 'auto_post', 'catch_up']));
    }
}
