<?php

namespace App\Notifications\Security;

use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to BOTH the old and new address (build plan Section 6.10) — the old
 * address must be notified even though it's no longer the login email,
 * since that's the standard way to catch an account takeover in progress.
 * Same content either way; ProfileService::update() sends this notification
 * twice, once per address, rather than branching wording per recipient. The
 * old-address send uses an anonymous route (no `User` row to notify), so
 * the database channel is automatically skipped for it — see
 * SecurityNotification::via().
 */
class EmailAddressChanged extends SecurityNotification
{
    use Queueable;

    public function __construct(
        private readonly string $oldEmail,
        private readonly string $newEmail,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->greeting(MailGreeting::for($notifiable))->error()
            ->subject('Your account email address was changed')
            ->line("The email address on your account was changed from {$this->oldEmail} to {$this->newEmail}.")
            ->line("If you didn't make this change, contact support immediately — whoever changed it may have access to your account.");
    }
}
