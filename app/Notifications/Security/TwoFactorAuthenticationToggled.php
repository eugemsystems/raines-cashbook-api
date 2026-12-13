<?php

namespace App\Notifications\Security;

use App\Support\MailGreeting;
use App\Support\MailLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Build plan Section 6.10 — disabling 2FA is called out as a high-risk
 * event to treat with the same urgency as a password change, so both
 * directions get a notification, not just enabling.
 */
class TwoFactorAuthenticationToggled extends SecurityNotification
{
    use Queueable;

    public function __construct(private readonly bool $enabled) {}

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting(MailGreeting::for($notifiable));

        if ($this->enabled) {
            return $message
                ->subject('Two-factor authentication enabled')
                ->line('Two-factor authentication was just enabled on your account.')
                ->line("If you didn't do this, contact support immediately.");
        }

        return $message
            ->subject('Two-factor authentication disabled')
            ->line('Two-factor authentication was just disabled on your account.')
            ->line("If you didn't do this, your account may be compromised — contact support immediately and reset your password.")
            ->action('Reset password', MailLinks::forgotPassword($notifiable));
    }
}
