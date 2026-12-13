<?php

namespace App\Http\Requests\Api\V1\Notes;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNotePositionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the controller's own ownership check instead.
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
            'position_x' => ['required', 'integer', 'min:0'],
            'position_y' => ['required', 'integer', 'min:0'],
            'z_index' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
