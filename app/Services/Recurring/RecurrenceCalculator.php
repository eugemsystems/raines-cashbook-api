<?php

namespace App\Services\Recurring;

use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/** Pure date maths for recurring rules. Monthly/yearly runs on day 31 fall on the last day of shorter months. */
class RecurrenceCalculator
{
    /** The first occurrence on or after the rule's start (aligned to by_weekday / by_monthday). */
    public function first(RecurringRule $rule): CarbonImmutable
    {
        $start = CarbonImmutable::parse($rule->starts_on->toDateString());

        return match ($rule->frequency) {
            'weekly' => $rule->by_weekday === null ? $start : $start->addDays((($rule->by_weekday - $start->dayOfWeekIso) + 7) % 7),
            'monthly' => $rule->by_monthday === null ? $start : $this->clampDay($start, $rule->by_monthday, $start),
            default => $start,
        };
    }

    /** The occurrence after `$current` (itself a valid occurrence date). */
    public function next(RecurringRule $rule, CarbonImmutable $current): CarbonImmutable
    {
        $n = max(1, (int) $rule->interval);
        $anchor = CarbonImmutable::parse($rule->starts_on->toDateString());

        return match ($rule->frequency) {
            'daily' => $current->addDays($n),
            'weekly' => $current->addWeeks($n),
            'monthly' => $this->clampDay($current->startOfMonth()->addMonthsNoOverflow($n), $rule->by_monthday ?? $anchor->day, $current),
            'yearly' => $this->clampDay($current->startOfMonth()->addYearsNoOverflow($n), $anchor->day, $current),
            default => throw new \InvalidArgumentException("Unknown frequency {$rule->frequency}."),
        };
    }

    /** @return list<CarbonImmutable> every occurrence from `$from` up to and including `$to`, at most `$cap` */
    public function between(RecurringRule $rule, CarbonImmutable $from, CarbonImmutable $to, int $cap = 400): array
    {
        $out = [];

        for ($d = $from; $d->lte($to) && count($out) < $cap; $d = $this->next($rule, $d)) {
            $out[] = $d;
        }

        return $out;
    }

    private function clampDay(CarbonImmutable $month, int $day, CarbonImmutable $fallback): CarbonImmutable
    {
        $first = $month->startOfMonth();

        return $first->day(min($day, $first->daysInMonth));
    }
}
