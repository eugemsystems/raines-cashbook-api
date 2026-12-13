<?php

namespace App\Notifications\Channels;

use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Telegram's Bot API directly — a plain HTTP POST, no SDK needed.
 */
class TelegramChannel extends RelayChannel
{
    public function label(): string
    {
        return 'Telegram';
    }

    public function isConfigured(): bool
    {
        return filled(Setting::get('communications.telegram_bot_token'))
            && filled(Setting::get('communications.telegram_chat_id'));
    }

    public function deliver(string $text): Response
    {
        $token = Setting::get('communications.telegram_bot_token');

        return Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => Setting::get('communications.telegram_chat_id'),
            'text' => $text,
        ]);
    }
}
