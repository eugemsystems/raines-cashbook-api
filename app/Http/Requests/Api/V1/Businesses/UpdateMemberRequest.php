<?php

namespace App\Http\Requests\Api\V1\Businesses;

use App\Enums\BusinessRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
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
            'role' => ['sometimes', Rule::in(BusinessRole::assignableValues())],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ];
    }
}
