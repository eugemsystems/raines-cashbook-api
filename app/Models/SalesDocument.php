<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A quote or invoice a business sends to its own customer.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $contact_id
 * @property string $kind quote|invoice
 * @property int $seq
 * @property string $status
 * @property CarbonInterface $issue_date
 * @property CarbonInterface|null $due_date
 * @property string $currency
 * @property list<array{description: string, quantity: string, unit_price_minor: int, total_minor: int, tax_code_id?: string|null, tax_name?: string, tax_rate_bps?: int, tax_kind?: string|null, net_minor?: int, tax_minor?: int}> $items
 * @property bool $prices_include_tax
 * @property int $subtotal_minor
 * @property int $tax_rate_bps
 * @property int $tax_minor
 * @property int $total_minor
 * @property string|null $notes
 * @property string $share_token
 * @property bool $share_enabled
 * @property int|null $quote_id
 * @property-read Contact|null $contact
 */
class SalesDocument extends Model
{
    use BelongsToBusiness, HasPublicUlid, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['share_token'];

    protected function casts(): array
    {
        return ['share_enabled' => 'boolean', 'items' => 'array', 'issue_date' => 'date', 'due_date' => 'date', 'seq' => 'integer', 'subtotal_minor' => 'integer', 'tax_rate_bps' => 'integer', 'tax_minor' => 'integer', 'total_minor' => 'integer', 'prices_include_tax' => 'boolean'];
    }

    /** True when each line carries its own tax code (documents made before that have one "Tax %" for all lines). */
    public function hasLineTax(): bool
    {
        return collect($this->items)->contains(fn (array $line): bool => array_key_exists('tax_code_id', $line));
    }

    /**
     * Tax per code: one row per tax code used on the lines, in order of first use. An older document with one
     * "Tax %" is one row covering every line, so it shows and prints exactly as before.
     *
     * @return list<array{tax_code_id: string|null, name: string, rate_bps: int, kind: string|null, net_minor: int, tax_minor: int, gross_minor: int}>
     */
    public function taxBreakdown(): array
    {
        if (! $this->hasLineTax()) {
            return [[
                'tax_code_id' => null, 'name' => $this->tax_rate_bps > 0 ? 'Tax' : 'No tax', 'rate_bps' => $this->tax_rate_bps, 'kind' => $this->tax_rate_bps > 0 ? 'output' : null,
                'net_minor' => $this->subtotal_minor, 'tax_minor' => $this->tax_minor, 'gross_minor' => $this->subtotal_minor + $this->tax_minor,
            ]];
        }

        $rows = [];

        foreach ($this->items as $line) {
            $key = ($line['tax_code_id'] ?? '').'|'.($line['tax_rate_bps'] ?? 0);
            $rows[$key] ??= ['tax_code_id' => $line['tax_code_id'] ?? null, 'name' => (string) ($line['tax_name'] ?? 'No tax'), 'rate_bps' => (int) ($line['tax_rate_bps'] ?? 0), 'kind' => $line['tax_kind'] ?? null, 'net_minor' => 0, 'tax_minor' => 0, 'gross_minor' => 0];
            $rows[$key]['net_minor'] += (int) ($line['net_minor'] ?? $line['total_minor']);
            $rows[$key]['tax_minor'] += (int) ($line['tax_minor'] ?? 0);
            $rows[$key]['gross_minor'] += (int) ($line['net_minor'] ?? $line['total_minor']) + (int) ($line['tax_minor'] ?? 0);
        }

        return array_values($rows);
    }

    public function number(): string
    {
        return sprintf('%s-%04d', $this->kind === 'quote' ? 'QUO' : 'INV', $this->seq);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /** @return HasMany<CreditRecord, $this> what this invoice is owed and what was paid against it */
    public function records(): HasMany
    {
        return $this->hasMany(CreditRecord::class);
    }
}
