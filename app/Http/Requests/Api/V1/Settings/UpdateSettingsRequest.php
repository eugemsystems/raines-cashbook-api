<?php

namespace App\Http\Requests\Api\V1\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the `can:manage-settings` route middleware instead.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * One rule per known setting key — everything else about the payload
     * shape is dynamic, but the set of valid keys isn't.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (config('settings.definitions') as $key => $definition) {
            if ($key === 'branding.logo_path') {
                continue;
            }

            $rules[$key] = match ($definition['type']) {
                'number' => ['nullable', 'numeric'],
                'email' => ['nullable', 'email'],
                'boolean' => ['nullable', 'boolean'],
                'select' => ['nullable', Rule::in($definition['options'] ?? [])],
                default => ['nullable', 'string'],
            };
        }

        return $rules;
    }
}
