<?php

namespace App\Services\Reports;

/**
 * Everything a report shows, independent of the file format. Amounts are strings in major units ("1250.50") in the
 * business currency so every renderer prints the same figures.
 */
final readonly class ReportData
{
    /**
     * @param  array{cash_in: string, cash_out: string, net: string, count: int, currency: string}  $totals
     * @param  list<array{key: string, label: string}>  $columns
     * @param  list<array<string, string|int|null>>  $rows
     * @param  array<string, mixed>  $meta  business name, book name, period text, generated at
     */
    public function __construct(
        public string $type,
        public string $title,
        public array $meta,
        public array $totals,
        public array $columns,
        public array $rows,
    ) {}
}
