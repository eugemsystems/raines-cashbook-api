<?php

namespace App\Http\Requests\Api\V1\Cashbooks\Concerns;

use App\Services\Cashbooks\EntryFilter;
use Illuminate\Validation\Rule;

/** Validation rules for the shared entry filter DSL (docs §7.3). */
trait EntryFilterRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function filterRules(): array
    {
        $list = ['sometimes', 'array', 'max:100'];

        return [
            'duration' => ['sometimes', Rule::in(EntryFilter::DURATIONS)],
            'from' => ['required_if:duration,custom', 'nullable', 'date'],
            'to' => ['required_if:duration,custom', 'nullable', 'date', 'after_or_equal:from'],
            // Only entries in this currency (reports across cashbooks are per currency).
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'types' => ['sometimes', 'array', 'max:2'],
            'types.*' => [Rule::in(['in', 'out'])],
            'contacts' => $list, 'contacts.*' => ['string', 'max:40'],
            'members' => $list, 'members.*' => ['string', 'max:40'],
            'payment_modes' => $list, 'payment_modes.*' => ['string', 'max:40'],
            'categories' => $list, 'categories.*' => ['string', 'max:40'],
            'accounts' => $list, 'accounts.*' => ['string', 'max:40'],
            'tags' => $list, 'tags.*' => ['string', 'max:40'],
            'tax_codes' => $list, 'tax_codes.*' => ['string', 'max:40'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'amount_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'amount_max' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'sort' => ['sometimes', Rule::in(['entry_at', 'amount'])],
            'dir' => ['sometimes', Rule::in(['asc', 'desc'])],
            'include_transfers' => ['sometimes', 'boolean'],
            'custom' => ['sometimes', 'array', 'max:20'],
            'custom.*' => ['nullable', 'string', 'max:200'],
        ];
    }
}
