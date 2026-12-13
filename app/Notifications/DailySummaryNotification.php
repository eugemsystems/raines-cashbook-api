<?php

namespace App\Notifications;

use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DailySummaryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public readonly string $subject, public readonly array $lines, public readonly string $businessUlid)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) (config('platform.client_url') ?: config('app.url')), '/');
        $mail = (new MailMessage)->greeting(MailGreeting::for($notifiable))->subject($this->subject);

        foreach ($this->lines as $line) {
            // Names typed by users are shown as written, never read as links or formatting.
            $mail->line((string) preg_replace('/([\\\\`*_\[\]<>])/', '\\\\$1', $line));
        }

        return $mail
            ->action('Open the cashbook', "{$base}/b/{$this->businessUlid}")
            ->line('You get this because the evening summary is switched on under Business Settings, where you can change the time or switch it off.');
    }
}
