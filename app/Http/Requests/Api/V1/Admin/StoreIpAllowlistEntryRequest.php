<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreIpAllowlistEntryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the `can:manage-users` route middleware, not here.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The CIDR format itself is validated by IpAllowlistService::add(),
     * not here — it needs the same parsing logic isAllowed() uses, so
     * there's exactly one place that decides what a valid entry looks like.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cidr' => ['required', 'string', 'max:64'],
            'label' => ['nullable', 'string', 'max:255'],
        ];
    }
}
