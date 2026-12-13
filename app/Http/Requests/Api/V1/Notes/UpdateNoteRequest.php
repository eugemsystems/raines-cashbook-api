<?php

namespace App\Http\Requests\Api\V1\Notes;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the controller's own ownership check instead — a note has
     * no shared access, so the only question is "is this yours?".
     */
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
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'color' => ['sometimes', Rule::in(['yellow', 'pink', 'blue', 'green', 'purple'])],
            'is_pinned' => ['sometimes', 'boolean'],
        ];
    }
}
