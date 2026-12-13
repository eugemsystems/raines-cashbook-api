<?php

namespace App\Http\Requests\Api\V1\Businesses;

use App\Support\Money\Currency;
use Illuminate\Validation\Rule;

class UpdateBusinessRequest extends StoreBusinessRequest
{
    public function rules(): array
    {
        return ['name' => ['sometimes', 'required', 'string', 'max:120']] + $this->profileRules(false) + [
            // Other currencies the business keeps cashbooks in, besides its main one.
            'extra_currencies' => ['sometimes', 'array', 'max:10'],
            'extra_currencies.*' => [Rule::in(Currency::supportedCodes())],
            // Only to relabel a main currency entered wrongly: the business name, typed out.
            'currency_confirm_name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
