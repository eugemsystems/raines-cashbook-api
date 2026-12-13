<?php

namespace App\Services;

use App\Models\Setting;
use App\Notifications\Channels\SlackWebhookChannel;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\TwilioSmsChannel;
use App\Notifications\Channels\TwilioWhatsAppChannel;

/**
 * The build plan's "Communications" settings tab — which channels a
 * security notification actually goes out on. `database` is always on
 * (Laravel's own notifications table, already wired) and isn't
 * configurable; every other channel is additive — enabling it doesn't
 * replace email, it adds an ops-alert relay alongside it.
 */
class NotificationChannelResolver
{
    /**
     * @return array<int, string>
     */
    public function securityNotificationChannels(): array
    {
        $channels = ['database'];

        if ($this->flag('communications.email_enabled', true)) {
            $channels[] = 'mail';
        }

        return [...$channels, ...$this->relayChannels()];
    }

    /**
     * The ops-alert relays only (Slack/SMS/WhatsApp/Telegram) — for events
     * with no specific person to notify (a failed backup, a missed
     * scheduled task), so no 'database'/'mail' channel that needs one.
     *
     * @return list<string>
     */
    public function opsAlertChannels(): array
    {
        return $this->relayChannels();
    }

    /**
     * @return list<string>
     */
    private function relayChannels(): array
    {
        $channels = [];

        if ($this->flag('communications.slack_enabled', false) && filled(Setting::get('communications.slack_webhook_url'))) {
            $channels[] = SlackWebhookChannel::class;
        }

        if ($this->flag('communications.sms_enabled', false) && $this->smsConfigured()) {
            $channels[] = TwilioSmsChannel::class;
        }

        if ($this->flag('communications.whatsapp_enabled', false) && $this->whatsappConfigured()) {
            $channels[] = TwilioWhatsAppChannel::class;
        }

        if ($this->flag('communications.telegram_enabled', false) && $this->telegramConfigured()) {
            $channels[] = TelegramChannel::class;
        }

        return $channels;
    }

    private function flag(string $key, bool $default): bool
    {
        $value = Setting::get($key);

        return $value === null ? $default : $value === '1';
    }

    private function smsConfigured(): bool
    {
        return filled(Setting::get('communications.sms_account_sid'))
            && filled(Setting::get('communications.sms_auth_token'))
            && filled(Setting::get('communications.sms_from_number'))
            && filled(Setting::get('communications.sms_to_number'));
    }

    private function whatsappConfigured(): bool
    {
        return filled(Setting::get('communications.sms_account_sid'))
            && filled(Setting::get('communications.sms_auth_token'))
            && filled(Setting::get('communications.whatsapp_from_number'))
            && filled(Setting::get('communications.whatsapp_to_number'));
    }

    private function telegramConfigured(): bool
    {
        return filled(Setting::get('communications.telegram_bot_token'))
            && filled(Setting::get('communications.telegram_chat_id'));
    }
}
