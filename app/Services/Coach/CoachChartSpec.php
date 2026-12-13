<?php

namespace App\Services\Coach;

/** A chart the model wants drawn. Only plain data passes: the client renders it, so there is never HTML or script. */
final class CoachChartSpec
{
    public const TYPES = ['pie', 'bar', 'line'];

    /**
     * @param  array<string, mixed>  $spec
     * @return array{type: string, title: string, labels: list<string>, series: list<array{name: string, data: list<float|int>}>}
     *
     * @throws \InvalidArgumentException with a message the model can act on
     */
    public static function validate(array $spec): array
    {
        $type = (string) ($spec['type'] ?? '');

        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('type must be one of: '.implode(', ', self::TYPES).'.');
        }

        $labels = $spec['labels'] ?? null;

        if (! is_array($labels) || $labels === [] || count($labels) > 60) {
            throw new \InvalidArgumentException('labels must be a list of 1 to 60 strings.');
        }

        $labels = array_values(array_map(fn ($l): string => mb_substr(strip_tags(is_scalar($l) ? (string) $l : ''), 0, 60), $labels));
        $series = $spec['series'] ?? null;

        if (! is_array($series) || $series === [] || count($series) > 5 || ($type === 'pie' && count($series) !== 1)) {
            throw new \InvalidArgumentException('series must be a list of 1 to 5 {name, data} objects (exactly 1 for a pie chart).');
        }

        $clean = [];

        foreach ($series as $s) {
            $data = is_array($s) ? ($s['data'] ?? null) : null;

            if (! is_array($data) || count($data) !== count($labels) || array_filter($data, fn ($v): bool => ! is_int($v) && ! is_float($v)) !== []) {
                throw new \InvalidArgumentException('every series needs a numeric data list with one number per label.');
            }

            $clean[] = ['name' => mb_substr(strip_tags((string) ($s['name'] ?? '')), 0, 60), 'data' => array_values($data)];
        }

        return ['type' => $type, 'title' => mb_substr(strip_tags((string) ($spec['title'] ?? '')), 0, 120), 'labels' => $labels, 'series' => $clean];
    }
}
