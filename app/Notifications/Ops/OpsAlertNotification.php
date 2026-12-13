<?php

namespace App\Notifications\Ops;

use App\Notifications\Contracts\HasMailSummary;
use App\Services\NotificationChannelResolver;
use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A system-generated alert with no specific person to notify (a failed
 * backup, a missed scheduled task) — only the Communications relays
 * (Slack/SMS/WhatsApp/Telegram), never 'database'/'mail', since those are
 * inherently per-user and there's no user here. Dispatch to a fresh
 * `AnonymousNotifiable` — none of the relay channels read anything off the
 * notifiable itself (NotificationChannelResolver::opsAlertChannels()).
 */
class OpsAlertNotification extends Notification implements HasMailSummary, ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        private readonly string $subject,
        private readonly array $lines,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return app(NotificationChannelResolver::class)->opsAlertChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting(MailGreeting::for($notifiable))->subject($this->subject);

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail;
    }
}
