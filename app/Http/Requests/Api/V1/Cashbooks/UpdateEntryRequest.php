<?php

namespace App\Http\Requests\Api\V1\Cashbooks;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateEntryRequest extends StoreEntryRequest
{
    /**
     * Every field is optional on update; `version` (what the client last saw) is mandatory.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['type'] = ['sometimes', Rule::in(['in', 'out'])];
        $rules['amount'] = ['sometimes', 'string', 'max:120'];
        $rules['version'] = ['required', 'integer', 'min:1'];

        return $rules;
    }
}
