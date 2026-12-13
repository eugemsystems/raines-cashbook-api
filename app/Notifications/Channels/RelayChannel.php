<?php

namespace App\Notifications\Channels;

use App\Notifications\Channels\Concerns\FormatsTextSummary;
use App\Notifications\Contracts\HasMailSummary;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared shape of the ops-alert relays (Slack, SMS, WhatsApp, Telegram):
 * one configured destination, one HTTP call. `deliver()` is the raw call —
 * the Settings "Send test" button uses it directly so a bad token or URL is
 * reported to the admin; `send()` is what a real notification goes through,
 * and never lets a relay outage break the action that triggered it (a
 * failed Slack post must not fail a password change) — it logs instead.
 */
abstract class RelayChannel
{
    use FormatsTextSummary;

    abstract public function label(): string;

    abstract public function isConfigured(): bool;

    /**
     * @throws Throwable On a network failure.
     */
    abstract public function deliver(string $text): Response;

    public function send(mixed $notifiable, HasMailSummary $notification): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $response = $this->deliver($this->textSummaryFor($notification, $notifiable));

            if ($response->failed()) {
                Log::warning("{$this->label()} notification was rejected.", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning("{$this->label()} notification could not be sent.", ['error' => $exception->getMessage()]);
        }
    }
}
