<?php

namespace App\Http\Requests\Api\V1\Cashbooks;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // capability + book access are enforced by route middleware / BusinessAccess
    }

    protected function prepareForValidation(): void
    {
        // A JSON number is as good as the string "500".
        if (is_int($this->input('amount')) || is_float($this->input('amount'))) {
            $this->merge(['amount' => (string) $this->input('amount')]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'string', 'max:120'], // an expression such as "100+200*3"; parsed by AmountParser
            'entry_at' => ['sometimes', 'nullable', 'date'],
            'account_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact' => ['sometimes', 'nullable', 'array'],
            'contact.name' => ['required_with:contact', 'string', 'max:150'],
            'contact.phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'contact.type' => ['sometimes', Rule::in(['customer', 'supplier'])],
            'category_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'payment_mode_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'tax_code_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'amount_includes_tax' => ['sometimes', 'boolean'],
            'fx_rate' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'custom' => ['sometimes', 'nullable', 'array', 'max:50'],
            'tag_ids' => ['sometimes', 'array', 'max:20'],
            'tag_ids.*' => ['string', 'max:40'],
        ];
    }
}
