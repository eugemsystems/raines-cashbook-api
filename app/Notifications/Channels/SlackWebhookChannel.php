<?php

namespace App\Notifications\Channels;

use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SlackWebhookChannel extends RelayChannel
{
    public function label(): string
    {
        return 'Slack';
    }

    public function isConfigured(): bool
    {
        return filled(Setting::get('communications.slack_webhook_url'));
    }

    public function deliver(string $text): Response
    {
        return Http::timeout(10)->post((string) Setting::get('communications.slack_webhook_url'), ['text' => $text]);
    }
}
