<?php

namespace App\Notifications;

use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A plain one-paragraph notice about a business (ownership change, removal, ...). */
class BusinessNoticeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $subject, public readonly string $body)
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
        return (new MailMessage)->greeting(MailGreeting::for($notifiable))->subject($this->subject)->line($this->body);
    }
}
