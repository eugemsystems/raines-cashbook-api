<?php

namespace App\Http\Requests\Api\V1\Cashbooks;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Many entries typed at once: each row has its own amount and remarks, everything else is chosen once. */
class StoreEntryBatchRequest extends FormRequest
{
    public const MAX_ROWS = 100;

    public function authorize(): bool
    {
        return true; // capability + book access are enforced by route middleware / BusinessAccess
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['in', 'out'])],
            'entry_at' => ['sometimes', 'nullable', 'date'],
            'contact_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact' => ['sometimes', 'nullable', 'array'],
            'contact.name' => ['required_with:contact', 'string', 'max:150'],
            'category_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'payment_mode_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*.amount' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'],
            'rows.*.remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['rows.*.amount' => 'amount', 'rows.*.remarks' => 'remarks', 'rows' => 'lines'];
    }
}
