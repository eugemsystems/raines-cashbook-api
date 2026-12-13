<?php

namespace App\Http\Requests\Api\V1\Todos;

use App\TodoCategory;
use App\TodoPriority;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTodoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the controller's own "only the creator may edit" check
     * instead — the same inline-ownership convention every other
     * personal-resource controller in this app uses (no Policy classes).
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
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category' => ['sometimes', Rule::in(array_column(TodoCategory::cases(), 'value'))],
            'priority' => ['sometimes', Rule::in(array_column(TodoPriority::cases(), 'value'))],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
        ];
    }
}
