<?php

namespace App\Http\Requests\Api\V1\Businesses;

use App\Support\Money\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // creating a business is gated in StoreBusinessController; editing one by the business role
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']] + $this->profileRules(true);
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function profileRules(bool $creating): array
    {
        $optional = $creating ? ['nullable'] : ['sometimes', 'nullable'];

        return [
            'business_category_id' => [...$optional, 'string', Rule::exists('business_categories', 'ulid')->where('is_active', true)],
            'business_subcategory_id' => [...$optional, 'string', Rule::exists('business_subcategories', 'ulid')->where('is_active', true)],
            'business_type_id' => [...$optional, 'string', Rule::exists('business_types', 'ulid')->where('is_active', true)],
            'address' => [...$optional, 'string', 'max:255'],
            'city' => [...$optional, 'string', 'max:120'],
            'country' => [...$optional, 'string', 'size:2', 'alpha'],
            'staff_size' => [...$optional, Rule::in(config('business_permissions.staff_sizes'))],
            'phone' => [...$optional, 'string', 'max:30'],
            'email' => [...$optional, 'email', 'max:255'],
            'tax_number' => [...$optional, 'string', 'max:60'],
            'registration_number' => [...$optional, 'string', 'max:60'],
            'currency' => [...$optional, Rule::in(Currency::supportedCodes())],
            'timezone' => [...$optional, 'timezone:all'],
            'settings' => [...$optional, 'array'],
        ];
    }
}
