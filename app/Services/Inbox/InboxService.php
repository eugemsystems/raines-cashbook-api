<?php

namespace App\Services\Inbox;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\InboxItem;
use App\Models\InboxSetting;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Ai\ReceiptExtractor;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email, WhatsApp and uploads land here as inbox items. The receipt reader fills in what it can; a person reviews and accepts
 * (or the business turns on auto-accept above a confidence threshold). Nothing reaches the ledger any other way.
 */
class InboxService
{
    public function __construct(
        private readonly ReceiptExtractor $reader,
        private readonly EntryService $entries,
        private readonly AuditLogService $audit,
    ) {}

    public function settings(Business $business): InboxSetting
    {
        return InboxSetting::query()->forBusiness($business)->first()
            ?? InboxSetting::create(['business_id' => $business->id, 'email_token' => Str::lower(Str::random(32))]);
    }

    public function rotateAddress(Business $business): InboxSetting
    {
        $s = $this->settings($business);
        $s->update(['email_token' => Str::lower(Str::random(32))]);

        return $s;
    }

    public function emailAddress(InboxSetting $s): string
    {
        return $s->email_token.'@'.config('inbox.email_domain');
    }

    /** Is this sender one we accept mail or messages from? Team members, plus any extra allowed addresses. */
    public function senderAllowed(Business $business, InboxSetting $s, string $email): bool
    {
        $email = mb_strtolower(trim($email));

        if (in_array($email, array_map('mb_strtolower', (array) $s->allowed_senders), true)) {
            return true;
        }

        $ids = BusinessMember::query()->where('business_id', $business->id)->pluck('user_id');

        return User::query()->whereIn('id', $ids)->whereRaw('lower(email) = ?', [$email])->exists();
    }

    /**
     * @param  array{bytes: string, mime: string, name: string}|null  $file
     */
    public function ingest(Business $business, string $channel, ?string $sender, ?string $subject, ?string $body, ?array $file, ?string $externalId = null): ?InboxItem
    {
        if ($externalId !== null && InboxItem::query()->forBusiness($business)->where('external_id', $externalId)->exists()) {
            return null; // provider retry
        }

        $item = InboxItem::create([
            'business_id' => $business->id, 'channel' => $channel, 'sender' => $sender === null ? null : mb_substr($sender, 0, 190),
            'subject' => $subject === null ? null : mb_substr($subject, 0, 200), 'body' => $body === null ? null : mb_substr($body, 0, 5000),
            'external_id' => $externalId, 'status' => 'new',
        ]);

        if ($file !== null) {
            $path = 'inbox/'.$business->ulid.'/'.$item->ulid;
            Storage::disk('local')->put($path, $file['bytes']);
            $item->update(['file_path' => $path, 'file_name' => mb_substr($file['name'], 0, 200), 'file_mime' => $file['mime'], 'file_size' => strlen($file['bytes'])]);
        }

        return $this->process($item, $file['bytes'] ?? null);
    }

    public function process(InboxItem $item, ?string $bytes = null): InboxItem
    {
        $business = Business::query()->findOrFail($item->business_id);
        $extracted = null;
        $note = null;
        $confidence = 0.0;

        if ($item->file_path !== null) {
            try {
                $bytes ??= (string) Storage::disk('local')->get($item->file_path);
                $r = $this->reader->extractBytes($business, null, $bytes, (string) $item->file_mime, (string) $item->file_name);
                $extracted = array_intersect_key($r, array_flip(['vendor', 'date', 'currency', 'total', 'tax', 'line_items']));
                $confidence = (float) $r['confidence'];
            } catch (BusinessRuleException $e) {
                $note = mb_substr($e->getMessage(), 0, 200); // fill in by hand
            }
        } else {
            $extracted = ['vendor' => $item->subject, 'date' => null, 'currency' => $business->currency, 'total' => null, 'tax' => null, 'line_items' => []];
            $note = 'No attachment: enter the amount.';
        }

        $item->update(['status' => 'needs_review', 'extracted' => $extracted, 'confidence' => $confidence, 'note' => $note]);

        $s = $this->settings($business);

        if ($s->auto_accept && $extracted !== null && $confidence >= (float) $s->auto_accept_confidence && ! empty($extracted['total']) && ! empty($extracted['date'])) {
            try {
                return $this->accept($business, $business->owner, $item, [], null, true);
            } catch (BusinessRuleException|ValidationException) {
                return $item->refresh(); // stays in the review queue
            }
        }

        return $item->refresh();
    }

    /** @param array<string, mixed> $fields vendor, date, currency, total, tax */
    public function edit(InboxItem $item, array $fields): InboxItem
    {
        $this->assertOpen($item);
        $item->update(['extracted' => array_merge((array) $item->extracted, $fields)]);

        return $item;
    }

    /** @param array<string, mixed> $over book_id, account_id, type, category_id, contact_id, payment_mode_id, remarks */
    public function accept(Business $business, User $actor, InboxItem $item, array $over, ?string $ip, bool $auto = false): InboxItem
    {
        $this->assertOpen($item);
        $x = (array) $item->extracted;

        if (empty($x['total']) || empty($x['date'])) {
            throw ValidationException::withMessages(['total' => 'Add the amount and date before accepting.']);
        }

        $currency = (string) ($x['currency'] ?? $business->currency);
        $settings = $this->settings($business);
        $bookId = $over['book_id'] ?? null;
        $book = $bookId !== null
            ? Book::query()->forBusiness($business)->where('ulid', (string) $bookId)->first()
            : ($settings->default_book_id !== null ? Book::query()->forBusiness($business)->find($settings->default_book_id) : Book::query()->forBusiness($business)->whereNull('archived_at')->orderBy('id')->first());
        $book ?? throw ValidationException::withMessages(['book_id' => 'Choose a book.']);

        $account = isset($over['account_id'])
            ? MoneyAccount::query()->forBusiness($business)->where('ulid', (string) $over['account_id'])->first()
            : (MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('currency', $currency)->orderByDesc('is_default')->orderBy('id')->first());
        $account ?? throw new BusinessRuleException('no_account_for_currency', "You have no account in {$currency}. Choose an account.");

        $data = ['type' => $over['type'] ?? 'out', 'amount' => (string) $x['total'], 'entry_at' => $x['date'].' 12:00:00', 'account_id' => $account->ulid, 'remarks' => $over['remarks'] ?? ($x['vendor'] ?? $item->subject)]
            + array_filter(array_intersect_key($over, array_flip(['category_id', 'contact_id', 'payment_mode_id'])), fn ($v): bool => $v !== null);
        $entry = $this->entries->create($business, $actor, $book, $data, $ip, 'inbox');

        $item->update(['status' => 'accepted', 'entry_id' => $entry->id, 'decided_by' => $actor->id]);
        $this->audit->record($auto ? 'inbox.auto_accepted' : 'inbox.accepted', $actor, $business, ['item' => $item->ulid, 'entry' => $entry->ulid], $ip);

        return $item;
    }

    public function reject(Business $business, User $actor, InboxItem $item, ?string $ip): InboxItem
    {
        $this->assertOpen($item);
        $item->update(['status' => 'rejected', 'decided_by' => $actor->id]);
        $this->audit->record('inbox.rejected', $actor, $business, ['item' => $item->ulid], $ip);

        return $item;
    }

    private function assertOpen(InboxItem $item): void
    {
        if (! in_array($item->status, ['needs_review', 'new', 'failed'], true)) {
            throw new BusinessRuleException('inbox_closed', 'That item was already '.$item->status.'.');
        }
    }
}
