<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VerifyEmailRequest extends FormRequest
{
    /**
     * The link carries its own proof (signed, and hashed to the address), so
     * whoever opens it does not have to be signed in. Someone signed in as
     * another person is still refused.
     */
    public function authorize(): bool
    {
        $user = $this->target();

        if ($user === null || ($this->user() !== null && ! $this->user()->is($user))) {
            return false;
        }

        return hash_equals(sha1($user->getEmailForVerification()), (string) $this->route('hash'));
    }

    public function target(): ?User
    {
        return User::query()->find($this->route('id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //
        ];
    }
}
