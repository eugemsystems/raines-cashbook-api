<?php

namespace App\Http\Controllers\Api\V1\Inbox;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\InboxSetting;
use App\Models\User;
use App\Services\Ai\ReceiptExtractor;
use App\Services\Businesses\BusinessAccess;
use App\Services\Inbox\InboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

/**
 * Provider callbacks (no session, no token). Both are signature-verified; anything we cannot attribute is dropped with a plain
 * 200 so providers do not retry and nobody can probe which addresses or numbers exist.
 */
class InboundWebhookController extends Controller
{
    public function __construct(private readonly InboxService $inbox, private readonly BusinessAccess $access) {}

    /** Generic inbound-parse JSON: {to, from, subject, text, message_id, attachments:[{name, content_type, content(base64)}]}. */
    public function email(Request $request): JsonResponse
    {
        $secret = (string) config('inbox.email_secret');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        abort_if($secret === '' || ! hash_equals($expected, (string) $request->header('X-Inbound-Signature')), 401, 'Bad signature.');

        $to = mb_strtolower((string) $request->input('to'));
        $token = explode('@', trim(preg_replace('/^.*<|>.*$/', '', $to) ?: $to))[0];
        $settings = InboxSetting::query()->where('email_token', $token)->where('email_enabled', true)->first();
        $from = mb_strtolower(trim((string) preg_replace('/^.*<|>.*$/', '', (string) $request->input('from'))));

        if ($settings === null) {
            return response()->json(['status' => 'ignored']);
        }

        $business = Business::query()->find($settings->business_id);

        if ($business === null || ! $this->inbox->senderAllowed($business, $settings, $from)) {
            return response()->json(['status' => 'ignored']);
        }

        $file = null;

        foreach ((array) $request->input('attachments', []) as $a) {
            $bytes = base64_decode((string) ($a['content'] ?? ''), true);

            if ($bytes !== false && $bytes !== '' && strlen($bytes) <= (int) config('inbox.max_attachment_bytes') && in_array($a['content_type'] ?? '', ReceiptExtractor::MIMES, true)) {
                $file = ['bytes' => $bytes, 'mime' => (string) $a['content_type'], 'name' => (string) ($a['name'] ?? 'attachment')];

                break;
            }
        }

        return $this->store($business, 'email', $from, (string) $request->input('subject'), (string) $request->input('text'), $file, $request->input('message_id') === null ? null : 'email:'.$request->input('message_id'));
    }

    /** Meta's verification handshake. */
    public function whatsappVerify(Request $request): Response
    {
        $token = (string) config('services.whatsapp.verify_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    /** WhatsApp Cloud API message webhook: image/document messages from a verified team member become inbox items. */
    public function whatsapp(Request $request): JsonResponse
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_if($secret === '' || ! hash_equals($expected, (string) $request->header('X-Hub-Signature-256')), 401, 'Bad signature.');

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['messages'] ?? []) as $m) {
                    $this->whatsappMessage($m);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /** @param array<string, mixed> $m */
    private function whatsappMessage(array $m): void
    {
        $from = preg_replace('/\D+/', '', (string) ($m['from'] ?? ''));
        $type = (string) ($m['type'] ?? '');

        if ($from === '' || ! in_array($type, ['image', 'document'], true)) {
            return;
        }

        $user = User::query()->whereNotNull('phone')->get()->first(fn (User $u): bool => preg_replace('/\D+/', '', (string) $u->phone) === $from);
        $ids = $user === null ? [] : BusinessMember::query()->where('user_id', $user->id)->pluck('business_id')->all();
        $settings = InboxSetting::query()->whereIn('business_id', $ids)->where('whatsapp_enabled', true)->orderBy('id')->first();
        $business = $settings === null ? null : Business::query()->find($settings->business_id);

        if ($user === null || $business === null || ! $this->access->can($user, $business, 'entries.create')) {
            return;
        }

        $mediaId = (string) ($m[$type]['id'] ?? '');
        $file = $this->fetchMedia($mediaId, (string) ($m[$type]['mime_type'] ?? ''), (string) ($m[$type]['filename'] ?? 'whatsapp-'.$type));

        $this->store($business, 'whatsapp', $from, null, (string) ($m[$type]['caption'] ?? ''), $file, 'wa:'.($m['id'] ?? $mediaId));
    }

    /** @return array{bytes: string, mime: string, name: string}|null */
    private function fetchMedia(string $mediaId, string $mime, string $name): ?array
    {
        $token = (string) config('services.whatsapp.token');

        if ($mediaId === '' || $token === '') {
            return null;
        }

        try {
            $base = (string) config('services.whatsapp.graph_url', 'https://graph.facebook.com/v20.0');
            $meta = Http::withToken($token)->timeout(15)->get("$base/$mediaId")->throw()->json();
            $bytes = Http::withToken($token)->timeout(30)->get((string) ($meta['url'] ?? ''))->throw()->body();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $mime = (string) ($meta['mime_type'] ?? $mime);

        return strlen($bytes) <= (int) config('inbox.max_attachment_bytes') && in_array($mime, ReceiptExtractor::MIMES, true) ? ['bytes' => $bytes, 'mime' => $mime, 'name' => $name] : null;
    }

    /** @param array{bytes: string, mime: string, name: string}|null $file */
    private function store(Business $business, string $channel, string $sender, ?string $subject, ?string $body, ?array $file, ?string $externalId): JsonResponse
    {
        $item = $this->inbox->ingest($business, $channel, $sender, $subject, $body, $file, $externalId);

        return response()->json(['status' => $item === null ? 'duplicate' : 'received']);
    }
}
