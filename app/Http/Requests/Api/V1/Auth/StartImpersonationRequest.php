<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\ImpersonationMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StartImpersonationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the `can:manage-users` route middleware instead.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['sometimes', new Enum(ImpersonationMode::class)],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
