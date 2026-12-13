<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

/**
 * Verifies a Google reCAPTCHA v2 token against Google's siteverify API.
 *
 * A no-op whenever reCAPTCHA isn't configured (build plan, Section 9 —
 * this is one of the settings that can be turned on/off entirely via
 * the system settings page), so login/register keep working normally
 * for any install that hasn't set it up.
 */
class Recaptcha implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('services.recaptcha.secret_key');

        if (blank($secret)) {
            return;
        }

        if (blank($value)) {
            $fail('Please complete the reCAPTCHA challenge.');

            return;
        }

        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret' => $secret,
            'response' => $value,
        ]);

        if (! $response->json('success')) {
            $fail('The reCAPTCHA verification failed. Please try again.');
        }
    }
}
