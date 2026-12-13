<?php

namespace App\Services\Reconciliation;

/**
 * Deterministic statement-line to entry matching (docs §21.5). Pure: no database, no clock, no model calls.
 * Each stage only sees what the previous one left over, and an entry or line is used at most once per run.
 *
 * Lines and entries carry SIGNED amounts in the account's minor units (money in +, money out -).
 *
 * Confidence guide: exact with reference 0.99 · exact unique 0.90 · exact closest-date 0.80 · fuzzy 0.60-0.89 · combination 0.55-0.70.
 */
class MatchEngine
{
    /** @var array<string, list<string>> */
    private array $tokenCache = [];

    /** @var array<string, int> */
    private array $stamps = [];

    /**
     * @param  array<int, array{id: int, date: string, amount: int, text: string, ref: ?string}>  $lines
     * @param  array<int, array{id: int, date: string, amount: int, text: string}>  $entries
     * @param  array{days?: int, tolerance?: float, max_combo?: int, max_candidates?: int, max_ops?: int, max_combo_lines?: int}  $options
     * @return list<array{line_id: int, allocations: array<int, array{entry_id: int, allocated: int}>, method: string, confidence: float}>
     */
    public function suggest(array $lines, array $entries, array $options = []): array
    {
        $days = $options['days'] ?? 3;
        $tolerance = $options['tolerance'] ?? 0.02;
        $maxCombo = $options['max_combo'] ?? 4;
        $maxCandidates = $options['max_candidates'] ?? 20;
        $maxOps = $options['max_ops'] ?? 20000;
        $comboLines = $options['max_combo_lines'] ?? 2000; // combination search only for this many leftovers: it is the expensive stage

        $freeLines = [];
        $freeEntries = [];

        foreach ($lines as $l) {
            $freeLines[$l['id']] = $l;
        }

        foreach ($entries as $e) {
            $freeEntries[$e['id']] = $e;
        }

        $out = [];
        /** @param array<int, array{entry_id: int, allocated: int}> $pairs */
        $take = function (int $lineId, array $pairs, string $method, float $confidence) use (&$out, &$freeLines, &$freeEntries): void {
            $out[] = ['line_id' => $lineId, 'allocations' => $pairs, 'method' => $method, 'confidence' => round($confidence, 3)];
            unset($freeLines[$lineId]);

            foreach ($pairs as $p) {
                unset($freeEntries[$p['entry_id']]);
            }
        };

        // Entries by amount (input order kept), so exact matching does not scan every entry for every line.
        $byAmount = [];

        foreach ($freeEntries as $id => $e) {
            $byAmount[$e['amount']][$id] = $e;
        }

        // 1. exact: same amount, date within the window.
        foreach ($freeLines as $line) {
            $near = array_filter($byAmount[$line['amount']] ?? [], fn (array $e): bool => isset($freeEntries[$e['id']]) && $this->gap($e['date'], $line['date']) <= $days);

            if ($near === []) {
                continue;
            }

            $withRef = $line['ref'] === null || mb_strlen($line['ref']) < 3 ? [] : array_filter($near, fn (array $e): bool => str_contains(mb_strtolower($e['text']), mb_strtolower($line['ref'])));

            if (count($withRef) === 1) {
                $take($line['id'], [['entry_id' => (int) array_key_first($withRef), 'allocated' => $line['amount']]], 'exact', 0.99);
            } elseif (count($near) === 1) {
                $take($line['id'], [['entry_id' => (int) array_key_first($near), 'allocated' => $line['amount']]], 'exact', 0.90);
            } else {
                $best = $this->closest($near, $line['date']);

                if ($best !== null) {
                    $take($line['id'], [['entry_id' => $best, 'allocated' => $line['amount']]], 'exact', 0.80);
                }
            }
        }

        // 2. fuzzy: same direction, amount within tolerance, scored on amount, wording and date.
        // Entries grouped by day and sorted by amount inside each day: a line only looks at the days around its date,
        // and inside each of them only at the amounts within the tolerance band (candidates are then taken in input order).
        $order = array_flip(array_keys($freeEntries));
        $perDay = [];

        foreach ($freeEntries as $id => $e) {
            $perDay[intdiv((int) strtotime($e['date']), 86400)][$id] = $e['amount'];
        }

        $index = [];

        foreach ($perDay as $day => $amounts) {
            asort($amounts);
            $index[$day] = ['ids' => array_keys($amounts), 'amounts' => array_values($amounts)];
        }

        unset($perDay);
        $reach = $days * 3 + 1;

        foreach ($freeLines as $line) {
            $best = null;
            $bestScore = 0.0;
            $band = (int) ceil($tolerance * max(1, abs($line['amount']))) + 1;
            $centre = intdiv((int) strtotime($line['date']), 86400);
            $candidates = [];

            for ($d = $centre - $reach; $d <= $centre + $reach; $d++) {
                if (! isset($index[$d])) {
                    continue;
                }

                $amounts = $index[$d]['amounts'];

                for ($k = $this->lowerBound($amounts, $line['amount'] - $band), $n = count($amounts); $k < $n && $amounts[$k] <= $line['amount'] + $band; $k++) {
                    $id = $index[$d]['ids'][$k];
                    isset($freeEntries[$id]) && $candidates[$order[$id]] = $freeEntries[$id];
                }
            }

            ksort($candidates);

            foreach ($candidates as $e) {
                if ($e['amount'] === 0 || ($e['amount'] <=> 0) !== ($line['amount'] <=> 0) || $this->gap($e['date'], $line['date']) > $days * 3) {
                    continue;
                }

                $diff = abs($e['amount'] - $line['amount']) / max(1, abs($line['amount']));

                if ($diff > $tolerance) {
                    continue;
                }

                // Best possible score if the wording matched perfectly: skip the (costly) text comparison when that cannot win.
                $ceiling = round(0.45 * ($tolerance > 0 ? 1 - $diff / $tolerance : 1.0) + 0.2 * max(0, 1 - $this->gap($e['date'], $line['date']) / max(1, $days * 3)) + 0.35, 3);

                if ($ceiling < 0.6 || $ceiling <= $bestScore) {
                    continue;
                }

                $score = $this->score($line, $e, $diff, $tolerance, $days * 3);

                if ($score > $bestScore) {
                    $best = $e;
                    $bestScore = $score;
                }
            }

            if ($best !== null && $bestScore >= 0.6) {
                $take($line['id'], [['entry_id' => $best['id'], 'allocated' => $line['amount']]], 'fuzzy', min(0.89, $bestScore));
            }
        }

        // 3. combinations (bounded subset-sum): one line to several entries, then several lines to one entry.
        $ops = 0;
        $entryDays = $this->byDay($freeEntries);
        $done = 0;

        foreach ($freeLines as $line) {
            if (++$done > $comboLines) {
                break;
            }

            $pool = $this->pool($freeEntries, $line, $days * 2, $maxCandidates, $entryDays);
            $hit = $this->subset(array_column($pool, 'amount', 'id'), $line['amount'], $maxCombo, $ops, $maxOps);

            if ($hit !== null) {
                $take($line['id'], array_map(fn (int $id): array => ['entry_id' => $id, 'allocated' => $freeEntries[$id]['amount']], $hit), 'combo', max(0.55, 0.75 - 0.05 * count($hit)));
            }
        }

        $lineDays = $this->byDay($freeLines);
        $done = 0;

        foreach ($freeEntries as $e) {
            if (++$done > $comboLines) {
                break;
            }

            $pool = $this->pool($freeLines, $e, $days * 2, $maxCandidates, $lineDays);
            $hit = $this->subset(array_column($pool, 'amount', 'id'), $e['amount'], min(3, $maxCombo), $ops, $maxOps);

            if ($hit !== null) {
                foreach ($hit as $lineId) {
                    $out[] = ['line_id' => $lineId, 'allocations' => [['entry_id' => $e['id'], 'allocated' => $freeLines[$lineId]['amount']]], 'method' => 'combo', 'confidence' => 0.55];
                    unset($freeLines[$lineId]);
                }

                unset($freeEntries[$e['id']]);
            }
        }

        return $out;
    }

    /**
     * @param  array{id: int, date: string, amount: int, text: string, ref?: ?string}  $line
     * @param  array{id: int, date: string, amount: int, text: string}  $entry
     */
    private function score(array $line, array $entry, float $diff, float $tolerance, int $window): float
    {
        $amount = $tolerance > 0 ? 1 - $diff / $tolerance : 1.0;
        $date = 1 - $this->gap($entry['date'], $line['date']) / max(1, $window);
        $text = $this->similarity($line['text'].' '.($line['ref'] ?? ''), $entry['text']);

        return round(0.45 * $amount + 0.2 * max(0, $date) + 0.35 * $text, 3);
    }

    private function similarity(string $a, string $b): float
    {
        $ta = $this->tokens($a);
        $tb = $this->tokens($b);

        if ($ta === [] || $tb === []) {
            return 0.0;
        }

        $shared = count(array_intersect($ta, $tb));

        return $shared / max(1, min(count($ta), count($tb)));
    }

    /** @return list<string> */
    private function tokens(string $s): array
    {
        if (isset($this->tokenCache[$s])) {
            return $this->tokenCache[$s];
        }

        count($this->tokenCache) > 50000 && $this->tokenCache = [];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $this->tokenCache[$s] = array_values(array_unique(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3)));
    }

    private function gap(string $a, string $b): int
    {
        $this->stamps[$a] ??= (int) strtotime($a);
        $this->stamps[$b] ??= (int) strtotime($b);

        return (int) abs(($this->stamps[$a] - $this->stamps[$b]) / 86400);
    }

    /** @param array<int, array{date: string}> $near */
    private function closest(array $near, string $date): ?int
    {
        $gaps = [];

        foreach ($near as $id => $e) {
            $gaps[$id] = $this->gap($e['date'], $date);
        }

        asort($gaps);
        $vals = array_values($gaps);

        return count($vals) > 1 && $vals[0] === $vals[1] ? null : (int) array_key_first($gaps);
    }

    /**
     * Items grouped by calendar day, so a lookup near a date only touches that week.
     *
     * @param  array<int, array{id: int, date: string, amount: int}>  $items
     * @return array<int, list<int>> day number => ids
     */
    private function byDay(array $items): array
    {
        $days = [];

        foreach ($items as $id => $i) {
            $days[intdiv((int) strtotime($i['date']), 86400)][] = $id;
        }

        return $days;
    }

    /**
     * Same-direction candidates near a date, closest first, capped so the search stays small.
     *
     * @param  array<int, array{id: int, date: string, amount: int}>  $items  current free items (the day index may list ones already used)
     * @param  array{date: string, amount: int}  $anchor
     * @param  array<int, list<int>>  $byDay
     * @return array<int, array{id: int, date: string, amount: int}>
     */
    private function pool(array $items, array $anchor, int $window, int $cap, array $byDay): array
    {
        $centre = intdiv((int) strtotime($anchor['date']), 86400);
        $ok = [];

        for ($d = $centre - $window - 1; $d <= $centre + $window + 1; $d++) {
            foreach ($byDay[$d] ?? [] as $id) {
                $i = $items[$id] ?? null;

                if ($i !== null && $i['amount'] !== 0 && ($i['amount'] <=> 0) === ($anchor['amount'] <=> 0) && abs($i['amount']) < abs($anchor['amount']) && $this->gap($i['date'], $anchor['date']) <= $window) {
                    $ok[$id] = $i;
                }
            }
        }

        uasort($ok, fn (array $x, array $y): int => [$this->gap($x['date'], $anchor['date']), $x['id']] <=> [$this->gap($y['date'], $anchor['date']), $y['id']]);

        return array_slice($ok, 0, $cap, true);
    }

    /** @param list<int> $sorted ascending */
    private function lowerBound(array $sorted, int $value): int
    {
        $lo = 0;
        $hi = count($sorted);

        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            $sorted[$mid] < $value ? $lo = $mid + 1 : $hi = $mid;
        }

        return $lo;
    }

    /**
     * Smallest group of 2..$max items summing exactly to $target, depth-first with a global operation cap.
     *
     * @param  array<int, int>  $amounts  id => signed amount
     * @return list<int>|null
     */
    private function subset(array $amounts, int $target, int $max, int &$ops, int $maxOps): ?array
    {
        $ids = array_keys($amounts);

        for ($size = 2; $size <= $max; $size++) {
            $found = $this->walk($ids, $amounts, $target, $size, 0, [], $ops, $maxOps);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, int>  $amounts
     * @param  list<int>  $chosen
     * @return list<int>|null
     */
    private function walk(array $ids, array $amounts, int $remaining, int $size, int $from, array $chosen, int &$ops, int $maxOps): ?array
    {
        if ($size === 0) {
            return $remaining === 0 ? $chosen : null;
        }

        for ($i = $from; $i < count($ids); $i++) {
            if (++$ops > $maxOps) {
                return null;
            }

            $found = $this->walk($ids, $amounts, $remaining - $amounts[$ids[$i]], $size - 1, $i + 1, [...$chosen, $ids[$i]], $ops, $maxOps);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
