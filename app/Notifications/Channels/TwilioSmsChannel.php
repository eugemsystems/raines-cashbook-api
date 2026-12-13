<?php

namespace App\Notifications\Channels;

use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Twilio's REST API directly (Http::withBasicAuth), not their SDK — this
 * kit avoids new composer dependencies for anything reachable with a plain
 * HTTP call.
 */
class TwilioSmsChannel extends RelayChannel
{
    public function label(): string
    {
        return 'SMS';
    }

    public function isConfigured(): bool
    {
        return filled(Setting::get('communications.sms_account_sid'))
            && filled(Setting::get('communications.sms_auth_token'))
            && filled(Setting::get('communications.sms_from_number'))
            && filled(Setting::get('communications.sms_to_number'));
    }

    public function deliver(string $text): Response
    {
        $sid = Setting::get('communications.sms_account_sid');

        return Http::timeout(10)->asForm()
            ->withBasicAuth((string) $sid, (string) Setting::get('communications.sms_auth_token'))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => Setting::get('communications.sms_from_number'),
                'To' => Setting::get('communications.sms_to_number'),
                'Body' => Str::limit($text, 1500),
            ]);
    }
}
