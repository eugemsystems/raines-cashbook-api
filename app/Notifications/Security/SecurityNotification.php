<?php

namespace App\Notifications\Security;

use App\Notifications\Contracts\HasMailSummary;
use App\Services\NotificationChannelResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;

/**
 * Shared base for every security event notification (build plan Section
 * 6.10) — `via()` and the database channel's `toArray()` are identical
 * across all of them, driven by the Communications settings tab
 * (NotificationChannelResolver) rather than each subclass hardcoding
 * `['mail']`. Every subclass still writes its own `toMail()`; the other
 * channels (Slack/SMS/WhatsApp/Telegram) derive a plain-text summary from
 * it automatically (see Channels\Concerns\FormatsTextSummary).
 */
abstract class SecurityNotification extends Notification implements HasMailSummary, ShouldQueue
{
    /**
     * Every channel but the in-app one is queued: mail/Slack/SMS/etc. are
     * network calls that must not slow the request. The database row is a
     * single insert and stays synchronous, so the notification bell shows
     * it instantly and doesn't depend on a queue worker running.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = app(NotificationChannelResolver::class)->securityNotificationChannels();

        // The database channel needs a real `notifications()` relation
        // (Eloquent's Notifiable trait) — an anonymous route (e.g.
        // EmailAddressChanged notifying an old address that no longer
        // belongs to any logged-in session) has no model to attach a
        // database row to.
        if ($notifiable instanceof AnonymousNotifiable) {
            $channels = array_values(array_diff($channels, ['database']));
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toMail($notifiable)->toArray();
    }
}
