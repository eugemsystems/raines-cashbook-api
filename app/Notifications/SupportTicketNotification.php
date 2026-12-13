<?php

namespace App\Notifications;

use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** News about a support ticket. Never carries the message text or files, so nothing private goes by email. */
class SupportTicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $channels */
    public function __construct(public readonly string $subject, public readonly string $body, public readonly string $url, public readonly array $channels)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting(MailGreeting::for($notifiable))->subject($this->subject)->line($this->body);

        return $this->url !== '' ? $mail->action('Open ticket', $this->url) : $mail;
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'support', 'title' => $this->subject, 'body' => $this->body, 'url' => $this->url];
    }
}
