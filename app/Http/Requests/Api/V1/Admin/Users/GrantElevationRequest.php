<?php

namespace App\Http\Requests\Api\V1\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GrantElevationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the `can:core.users.elevate` route middleware, not here.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::exists('roles', 'name')->whereNull('deleted_at')],
            'reason' => ['required', 'string', 'max:255'],
            'minutes' => ['required', 'integer', 'min:1', 'max:480'],
        ];
    }
}
