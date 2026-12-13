<?php

namespace App\Notifications\Security;

use App\Support\MailGreeting;
use App\Support\MailLinks;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

class PasswordChanged extends SecurityNotification
{
    use Queueable;

    public function __construct(
        private readonly string $device,
        private readonly ?string $ipAddress,
        private readonly CarbonImmutable $at,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->greeting(MailGreeting::for($notifiable))
            ->subject('Your password was changed')
            ->line("Your account's password was just changed from {$this->device}.")
            ->line('IP address: '.($this->ipAddress ?? 'unknown'))
            ->line('Time: '.$this->at->toDayDateTimeString())
            ->line("If this wasn't you, reset your password immediately and contact support.")
            ->action('Reset password', MailLinks::forgotPassword($notifiable));
    }
}
