<?php

namespace App\Services;

use App\Mail\TestMail;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\RelayChannel;
use App\Notifications\Channels\SlackWebhookChannel;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\TwilioSmsChannel;
use App\Notifications\Channels\TwilioWhatsAppChannel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Backs the "Send test" buttons on the Mail and Communications settings
 * pages: sends one real message through the SAVED configuration and reports
 * exactly what happened, so an admin can tell a working setup from one that
 * silently isn't (a wrong SMTP password, a revoked Slack webhook, ...).
 */
class CommunicationTester
{
    /**
     * @var array<string, class-string<RelayChannel>>
     */
    public const RELAYS = [
        'slack' => SlackWebhookChannel::class,
        'sms' => TwilioSmsChannel::class,
        'whatsapp' => TwilioWhatsAppChannel::class,
        'telegram' => TelegramChannel::class,
    ];

    /**
     * @return list<string>
     */
    public static function channels(): array
    {
        return ['email', ...array_keys(self::RELAYS)];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function test(string $channel, User $admin, ?string $to = null): array
    {
        if ($channel === 'email') {
            return $this->testEmail($to ?: $admin->email);
        }

        return $this->testRelay($channel);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function testEmail(string $to): array
    {
        $mailer = (string) config('mail.default');
        $host = config("mail.mailers.{$mailer}.host");
        $port = config("mail.mailers.{$mailer}.port");
        $via = $host ? "{$mailer}://{$host}".($port ? ":{$port}" : '') : "the {$mailer} mailer";
        $from = (string) config('mail.from.address');
        $previousTimeout = ini_get('default_socket_timeout');

        // An unreachable SMTP host would otherwise hold the request for a minute.
        ini_set('default_socket_timeout', '10');

        try {
            Mail::to($to)->send(new TestMail);
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => "Could not send through {$via}: ".Str::limit($exception->getMessage(), 300)];
        } finally {
            ini_set('default_socket_timeout', (string) $previousTimeout);
        }

        if ($mailer === 'log') {
            return ['ok' => true, 'message' => 'The mailer is set to "log", so the test email was written to the application log instead of being delivered. Configure SMTP host details to send real email.'];
        }

        return ['ok' => true, 'message' => "Test email sent to {$to} through {$via} (from {$from}). Check the inbox — if it never arrives, the server accepted it but delivery failed downstream."];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function testRelay(string $channel): array
    {
        $relay = app(self::RELAYS[$channel]);
        $label = $relay->label();

        if (! $relay->isConfigured()) {
            return ['ok' => false, 'message' => "{$label} isn't fully configured — save all of its fields first."];
        }

        try {
            $response = $relay->deliver('Test message from '.config('app.name').' — your '.$label.' notifications are working.');
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => "Could not reach {$label}: ".Str::limit($exception->getMessage(), 300)];
        }

        if ($response->failed()) {
            return ['ok' => false, 'message' => "{$label} rejected the message (HTTP {$response->status()}): ".Str::limit($response->body(), 300)];
        }

        $enabled = Setting::get("communications.{$channel}_enabled") === '1';

        return [
            'ok' => true,
            'message' => "Test message sent through {$label}.".($enabled ? '' : " Note: {$label} is switched off, so real notifications won't use it until you enable it."),
        ];
    }
}
