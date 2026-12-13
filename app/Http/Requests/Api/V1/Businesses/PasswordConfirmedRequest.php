<?php

namespace App\Http\Requests\Api\V1\Businesses;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Destructive owner actions re-ask for the password in the body (works for session and token clients). */
class PasswordConfirmedRequest extends FormRequest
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
            'password' => ['required', 'string', 'current_password'],
            'user_id' => ['sometimes', 'required', 'string'],
            'confirm_name' => ['sometimes', 'required', 'string'],
        ];
    }
}
