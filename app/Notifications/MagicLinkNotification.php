<?php

namespace App\Notifications;

use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MagicLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(private readonly string $url)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->greeting(MailGreeting::for($notifiable))
            ->subject('Your sign-in link')
            ->line('Click the button below to sign in. This link expires in 15 minutes and can only be used once.')
            ->action('Sign in', $this->url)
            ->line('If you did not request this link, no further action is required.');
    }
}
