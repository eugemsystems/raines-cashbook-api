<?php

namespace App\Notifications\Contracts;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Implemented by every notification that wants the custom ops-alert
 * channels (Slack/SMS/WhatsApp/Telegram — see
 * Channels\Concerns\FormatsTextSummary) to derive their plain-text summary
 * from its `toMail()` output, rather than writing a channel-specific
 * format method for each one.
 */
interface HasMailSummary
{
    public function toMail(object $notifiable): MailMessage;
}
