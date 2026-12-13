<?php

namespace App\Services\Payments;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\CashCollection;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Cash handed out against a one-time code. Someone files a request and is shown a six digit code once; they give it to the
 * collector; the person who holds the cash checks the code, hands the cash over, and only then is it cash out in a cashbook.
 */
class CashCollectionService
{
    public const MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly EntryService $entries, private readonly AuditLogService $audit) {}

    /**
     * @param  array{collector_name: string, amount: numeric-string|int|float, notes?: string|null, currency?: string|null}  $data
     * @return array{0: CashCollection, 1: string} the request and the code (shown once)
     */
    public function request(Business $business, User $by, Book $book, array $data, ?string $ip): array
    {
        $otp = $this->generate();

        $collection = CashCollection::create([
            'business_id' => $business->id, 'book_id' => $book->id, 'requested_by' => $by->id,
            'collector_name' => trim($data['collector_name']), 'amount' => round((float) $data['amount'], 2),
            'currency' => strtoupper((string) ($data['currency'] ?? $book->currency ?? $business->currency)),
            'notes' => $data['notes'] ?? null, 'otp_hash' => Hash::make($otp), 'otp_expires_at' => now()->addMinutes(self::MINUTES), 'status' => 'pending',
        ]);

        $this->audit->record('cash_collection.requested', $by, $business, ['collection' => $collection->ulid, 'amount' => (string) $collection->amount, 'currency' => $collection->currency, 'collector' => $collection->collector_name], $ip);

        return [$collection, $otp];
    }

    /** A fresh code when the first one ran out or was lost. The old code stops working. */
    public function newCode(CashCollection $c, Business $business, User $by, ?string $ip): string
    {
        if (! in_array($c->status, ['pending', 'expired', 'locked'], true)) {
            throw new BusinessRuleException('collection_closed', 'That request was already '.$c->status.'.');
        }

        $otp = $this->generate();
        $c->update(['otp_hash' => Hash::make($otp), 'otp_expires_at' => now()->addMinutes(self::MINUTES), 'otp_attempts' => 0, 'status' => 'pending']);
        $this->audit->record('cash_collection.new_code', $by, $business, ['collection' => $c->ulid], $ip);

        return $otp;
    }

    /** Check the code the collector brought and, if it is right, record the cash out. */
    public function issue(Business $business, User $by, CashCollection $c, string $code, ?string $ip): CashCollection
    {
        if ($c->status !== 'pending') {
            throw new BusinessRuleException('collection_closed', 'That request was already '.$c->status.'.');
        }

        if ($c->otp_expires_at->isPast()) {
            $c->update(['status' => 'expired']);
            throw new BusinessRuleException('code_expired', 'That code has run out. Ask for a new code.');
        }

        if (! Hash::check(trim($code), $c->otp_hash)) {
            $c->increment('otp_attempts');

            if ($c->otp_attempts >= self::MAX_ATTEMPTS) {
                $c->update(['status' => 'locked']);
                $this->audit->record('cash_collection.locked', $by, $business, ['collection' => $c->ulid], $ip);
                throw new BusinessRuleException('collection_locked', 'Too many wrong codes. This request is locked: ask for a new code.');
            }

            throw ValidationException::withMessages(['otp' => 'That code is not right. '.(self::MAX_ATTEMPTS - $c->otp_attempts).' tries left.']);
        }

        $book = Book::query()->forBusiness($business)->whereKey($c->book_id)->whereNull('archived_at')->first()
            ?? throw new BusinessRuleException('book_gone', 'The cashbook for this request is no longer available.');
        $account = MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('currency', $c->currency)->orderByDesc('is_default')->orderBy('id')->first()
            ?? throw new BusinessRuleException('no_account_for_currency', "You have no money account in {$c->currency}.");

        return DB::transaction(function () use ($business, $by, $c, $book, $account, $ip): CashCollection {
            $remarks = 'Cash collection · issued to '.$c->collector_name.' · asked by '.$c->requester->name.($c->notes ? ' · '.$c->notes : '');
            $entry = $this->entries->create($business, $by, $book, ['type' => 'out', 'amount' => (string) $c->amount, 'entry_at' => now()->toDateTimeString(), 'account_id' => $account->ulid, 'remarks' => $remarks], $ip, 'collections');
            $c->update(['status' => 'issued', 'issued_by' => $by->id, 'issued_at' => now(), 'entry_id' => $entry->id]);
            $this->audit->record('cash_collection.issued', $by, $business, ['collection' => $c->ulid, 'entry' => $entry->ulid, 'amount' => (string) $c->amount, 'currency' => $c->currency], $ip);

            return $c;
        });
    }

    public function cancel(Business $business, User $by, CashCollection $c, ?string $ip): CashCollection
    {
        if (! in_array($c->status, ['pending', 'expired', 'locked'], true)) {
            throw new BusinessRuleException('collection_closed', 'That request was already '.$c->status.'.');
        }

        $c->update(['status' => 'cancelled']);
        $this->audit->record('cash_collection.cancelled', $by, $business, ['collection' => $c->ulid], $ip);

        return $c;
    }

    private function generate(): string
    {
        return (string) random_int(100000, 999999);
    }
}
