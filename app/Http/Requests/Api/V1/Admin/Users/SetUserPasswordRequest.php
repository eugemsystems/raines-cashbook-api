<?php

namespace App\Http\Requests\Api\V1\Admin\Users;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class SetUserPasswordRequest extends FormRequest
{
    /**
     * Gated by the `core.users.set_password` route middleware instead.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same strength rules as any other password in the app
     * (Password::defaults(), stricter in production).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
