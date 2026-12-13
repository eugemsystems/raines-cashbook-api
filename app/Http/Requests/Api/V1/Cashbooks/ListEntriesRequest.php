<?php

namespace App\Http\Requests\Api\V1\Cashbooks;

use App\Http\Requests\Api\V1\Cashbooks\Concerns\EntryFilterRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The filter DSL (docs §7.3) plus cursor pagination; also used by the summary endpoint. */
class ListEntriesRequest extends FormRequest
{
    use EntryFilterRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->filterRules() + [
            'limit' => ['sometimes', 'integer', 'between:1,100'],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ];
    }
}
