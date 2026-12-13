<?php

namespace App\Services\Cashbooks;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The tax codes every business starts with. They are ordinary, editable rows: the owner confirms the Standard rate
 * (Zimbabwe VAT) in Business Settings > Tax. Nothing reads these rates from code after seeding.
 */
class DefaultTaxCodes
{
    /** @var list<array{name: string, code: string, rate_bps: int, kind: string}> */
    public const ROWS = [
        ['name' => 'Standard', 'code' => 'STD', 'rate_bps' => 1550, 'kind' => 'output'],
        ['name' => 'Zero-rated', 'code' => 'ZERO', 'rate_bps' => 0, 'kind' => 'zero_rated'],
        ['name' => 'Exempt', 'code' => 'EXEMPT', 'rate_bps' => 0, 'kind' => 'exempt'],
    ];

    /** Adds the codes this business does not have yet (by code); never changes existing ones. Returns how many were added. */
    public static function seedFor(int $businessId): int
    {
        $have = DB::table('tax_codes')->where('business_id', $businessId)->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();
        $added = 0;

        foreach (self::ROWS as $row) {
            if (in_array($row['code'], $have, true)) {
                continue;
            }

            DB::table('tax_codes')->insert($row + ['ulid' => strtolower((string) Str::ulid()), 'business_id' => $businessId, 'is_active' => true, 'inclusive_default' => false, 'created_at' => now(), 'updated_at' => now()]);
            $added++;
        }

        return $added;
    }
}
