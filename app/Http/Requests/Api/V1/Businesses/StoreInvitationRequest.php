<?php

namespace App\Http\Requests\Api\V1\Businesses;

use App\Enums\BusinessRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(BusinessRole::assignableValues())],
            'book_ids' => ['nullable', 'array', 'max:100'],
            'book_ids.*' => ['string', 'max:40'],
        ];
    }
}
