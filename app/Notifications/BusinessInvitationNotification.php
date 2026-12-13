<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Support\MailGreeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Business $business,
        public readonly BusinessInvitation $invitation,
        #[\SensitiveParameter] public readonly string $token,
        public readonly string $inviterName,
    ) {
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
        $url = $base.'/invitations/accept?token='.urlencode($this->token);

        return (new MailMessage)->greeting(MailGreeting::for($notifiable))
            ->subject("{$this->inviterName} invited you to {$this->business->name}")
            ->line("{$this->inviterName} invited you to join {$this->business->name} as {$this->invitation->role->label()}.")
            ->action('Accept invitation', $url)
            ->line('This invitation expires on '.$this->invitation->expires_at->toFormattedDateString().'.');
    }
}
