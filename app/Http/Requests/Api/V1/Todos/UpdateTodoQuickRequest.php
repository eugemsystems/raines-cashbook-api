<?php

namespace App\Http\Requests\Api\V1\Todos;

use App\TodoStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The two fields either the creator OR the assignee may change — checking
 * something off and starring it don't require the full edit permission.
 */
class UpdateTodoQuickRequest extends FormRequest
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
            'status' => ['sometimes', Rule::in(array_column(TodoStatus::cases(), 'value'))],
            'is_favorite' => ['sometimes', 'boolean'],
        ];
    }
}
