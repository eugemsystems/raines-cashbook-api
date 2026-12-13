<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Laravel's own password-reset email, sent through the queue (see
 * QueuedVerifyEmail). Asked for from the customer site, the link opens the
 * reset page there.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] string $token, public bool $customerSite = false)
    {
        parent::__construct($token);
    }

    protected function resetUrl(mixed $notifiable): string
    {
        $base = rtrim((string) config('platform.client_url'), '/');

        if (! $this->customerSite || $base === '') {
            return parent::resetUrl($notifiable);
        }

        return $base.'/reset-password?'.http_build_query(['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
    }
}
