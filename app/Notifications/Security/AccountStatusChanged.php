<?php

namespace App\Notifications\Security;

use App\Support\MailGreeting;
use App\UserStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

class AccountStatusChanged extends SecurityNotification
{
    use Queueable;

    public function __construct(private readonly UserStatus $status) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->greeting(MailGreeting::for($notifiable))->error()
            ->subject('Your account status has changed')
            ->line($this->status->blockedSignInMessage());
    }
}
