<?php

namespace App\Services\Cashbooks;

use App\Models\Business;
use Illuminate\Support\Carbon;

/**
 * The shared entry filter (docs §7.3): one immutable value object used by the entry
 * list, the summary, reports and the Coach. Built from validated request input.
 */
final readonly class EntryFilter
{
    /**
     * @param  list<string>  $types  'in' / 'out'
     * @param  list<string>  $contacts  contact ulids
     * @param  list<string>  $members  user ulids (created_by)
     * @param  list<string>  $paymentModes
     * @param  list<string>  $categories  category ulids, plus the sentinel "none" for uncategorised
     * @param  list<string>  $accounts
     * @param  list<string>  $tags
     * @param  list<string>  $taxCodes
     * @param  array<string, string>  $custom  custom field ulid => the value to match
     */
    public function __construct(
        public string $duration = 'all_time',
        public ?Carbon $from = null,
        public ?Carbon $to = null,
        public array $types = [],
        public array $contacts = [],
        public array $members = [],
        public array $paymentModes = [],
        public array $categories = [],
        public array $accounts = [],
        public array $tags = [],
        public array $taxCodes = [],
        public ?string $q = null,
        public ?int $amountMin = null,
        public ?int $amountMax = null,
        public string $sort = 'entry_at',
        public string $direction = 'desc',
        public bool $includeTransfers = true,
        public array $custom = [],
        public ?string $currency = null,
    ) {}

    public const DURATIONS = ['all_time', 'today', 'yesterday', 'this_month', 'last_month', 'this_year', 'custom'];

    /**
     * @param  array<string, mixed>  $input  already validated by EntryFilterRules
     */
    public static function fromArray(array $input, Business $business): self
    {
        $duration = (string) ($input['duration'] ?? 'all_time');
        [$from, $to] = self::range($duration, $input, $business->timezone);

        return new self(
            duration: $duration,
            from: $from,
            to: $to,
            types: array_values((array) ($input['types'] ?? [])),
            contacts: array_values((array) ($input['contacts'] ?? [])),
            members: array_values((array) ($input['members'] ?? [])),
            paymentModes: array_values((array) ($input['payment_modes'] ?? [])),
            categories: array_values((array) ($input['categories'] ?? [])),
            accounts: array_values((array) ($input['accounts'] ?? [])),
            tags: array_values((array) ($input['tags'] ?? [])),
            taxCodes: array_values((array) ($input['tax_codes'] ?? [])),
            q: isset($input['q']) && trim((string) $input['q']) !== '' ? trim((string) $input['q']) : null,
            amountMin: isset($input['amount_min']) ? (int) $input['amount_min'] : null,
            amountMax: isset($input['amount_max']) ? (int) $input['amount_max'] : null,
            sort: (string) ($input['sort'] ?? 'entry_at'),
            direction: (string) ($input['dir'] ?? 'desc'),
            includeTransfers: filter_var($input['include_transfers'] ?? true, FILTER_VALIDATE_BOOLEAN),
            custom: array_filter(array_map(fn ($v) => trim((string) $v), (array) ($input['custom'] ?? [])), fn ($v) => $v !== ''),
            currency: isset($input['currency']) && trim((string) $input['currency']) !== '' ? strtoupper(trim((string) $input['currency'])) : null,
        );
    }

    /**
     * "Today", "this month"... are evaluated in the business timezone and returned in UTC.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private static function range(string $duration, array $input, string $tz): array
    {
        $now = Carbon::now($tz);

        $range = match ($duration) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [
                isset($input['from']) ? Carbon::parse((string) $input['from'], $tz)->startOfDay() : null,
                isset($input['to']) ? Carbon::parse((string) $input['to'], $tz)->endOfDay() : null,
            ],
            default => [null, null],
        };

        return [$range[0]?->utc(), $range[1]?->utc()];
    }
}
