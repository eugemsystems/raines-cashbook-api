<?php

namespace App\Notifications\Security;

use App\Support\MailGreeting;
use App\Support\MailLinks;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Build plan Section 6.10 — fired only for a *new* device/IP combination,
 * never on every login (see LoginNotificationService), otherwise it trains
 * users to ignore it.
 */
class NewDeviceLogin extends SecurityNotification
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
            ->subject('New sign-in to your account')
            ->line("Your account was just signed into from a new device: {$this->device}.")
            ->line('IP address: '.($this->ipAddress ?? 'unknown'))
            ->line('Time: '.$this->at->toDayDateTimeString())
            ->line("If this wasn't you, reset your password immediately.")
            ->action('Reset password', MailLinks::forgotPassword($notifiable));
    }
}
