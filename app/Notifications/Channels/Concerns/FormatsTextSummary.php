<?php

namespace App\Notifications\Channels\Concerns;

use App\Notifications\Contracts\HasMailSummary;

/**
 * Every custom channel (Slack/SMS/WhatsApp/Telegram) is an ops-alert relay,
 * not a per-user delivery method the way mail/database are — there's no
 * per-user Slack ID or phone number in this data model, so these all send
 * to a single configured destination (build plan's "Communications"
 * settings tab). None of the notifications need a channel-specific format
 * method; this derives a plain-text summary from the mail version everyone
 * already writes.
 */
trait FormatsTextSummary
{
    protected function textSummaryFor(HasMailSummary $notification, mixed $notifiable): string
    {
        $mail = $notification->toMail($notifiable);

        return trim($mail->subject."\n\n".implode("\n", $mail->introLines));
    }
}
