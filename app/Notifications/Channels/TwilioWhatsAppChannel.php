<?php

namespace App\Notifications\Channels;

use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Twilio's WhatsApp Business API — the same REST endpoint as SMS, with
 * numbers prefixed `whatsapp:` and its own from/to settings (a WhatsApp
 * sender is a separate approved number from a plain SMS one).
 */
class TwilioWhatsAppChannel extends RelayChannel
{
    public function label(): string
    {
        return 'WhatsApp';
    }

    public function isConfigured(): bool
    {
        return filled(Setting::get('communications.sms_account_sid'))
            && filled(Setting::get('communications.sms_auth_token'))
            && filled(Setting::get('communications.whatsapp_from_number'))
            && filled(Setting::get('communications.whatsapp_to_number'));
    }

    public function deliver(string $text): Response
    {
        $sid = Setting::get('communications.sms_account_sid');

        return Http::timeout(10)->asForm()
            ->withBasicAuth((string) $sid, (string) Setting::get('communications.sms_auth_token'))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => 'whatsapp:'.Setting::get('communications.whatsapp_from_number'),
                'To' => 'whatsapp:'.Setting::get('communications.whatsapp_to_number'),
                'Body' => Str::limit($text, 1500),
            ]);
    }
}
