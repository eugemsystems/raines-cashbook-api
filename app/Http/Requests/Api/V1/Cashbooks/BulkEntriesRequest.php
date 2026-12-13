<?php

namespace App\Http\Requests\Api\V1\Cashbooks;

use App\Services\Cashbooks\EntryBulkService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkEntriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(EntryBulkService::ACTIONS)],
            'ids' => ['required', 'array', 'min:1', 'max:'.EntryBulkService::MAX],
            'ids.*' => ['string', 'max:40', 'distinct'],
            'book_id' => ['required_if:action,move,copy', 'nullable', 'string', 'max:40'],
            'category_id' => ['required_if:action,set_category', 'nullable', 'string', 'max:40'],
            'tax_code_id' => ['nullable', 'string', 'max:40'],
            'tag_id' => ['required_if:action,add_tag', 'nullable', 'string', 'max:40'],
            'payment_mode_id' => ['required_if:action,set_payment_mode', 'nullable', 'string', 'max:40'],
        ];
    }
}
