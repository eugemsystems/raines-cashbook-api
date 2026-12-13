<?php

namespace App\Services\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Businesses\BusinessAccess;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Applies one action to many entries. Each entry is authorised and changed on its own,
 * so one failure never blocks the rest; the caller gets the failures back by id.
 * Synchronous and capped at MAX; very large batches move to a queued job in a later phase.
 */
class EntryBulkService
{
    public const MAX = 200;

    public const ACTIONS = ['delete', 'move', 'copy', 'set_category', 'set_payment_mode', 'set_tax_code', 'add_tag'];

    public function __construct(private readonly EntryService $entries, private readonly BusinessAccess $access) {}

    /**
     * @param  list<string>  $entryIds  entry ulids
     * @param  array<string, mixed>  $params  book_id (move/copy), category_id, payment_mode_id
     * @return array{processed: int, failed: list<array{id: string, reason: string}>}
     */
    public function run(Business $business, User $actor, string $action, array $entryIds, array $params, ?string $ip = null): array
    {
        $target = null;

        if (in_array($action, ['move', 'copy'], true)) {
            $target = Book::query()->forBusiness($business)->where('ulid', (string) ($params['book_id'] ?? ''))->first()
                ?? throw ValidationException::withMessages(['book_id' => 'Choose a book.']);

            if (! $this->access->canAccessBook($actor, $business, $target) || ! $this->access->can($actor, $business, 'entries.create', $target)) {
                throw ValidationException::withMessages(['book_id' => 'You cannot add entries to that book.']);
            }
        }

        $entries = Entry::query()->forBusiness($business)->whereIn('ulid', $entryIds)->get()->keyBy('ulid');
        $processed = 0;
        $failed = [];

        foreach ($entryIds as $ulid) {
            $entry = $entries->get($ulid);

            if ($entry === null) {
                $failed[] = ['id' => $ulid, 'reason' => 'Not found.'];

                continue;
            }

            try {
                $this->one($business, $actor, $action, $entry, $target, $params, $ip);
                $processed++;
            } catch (ValidationException $e) {
                $failed[] = ['id' => $ulid, 'reason' => (string) collect($e->errors())->flatten()->first()];
            } catch (BusinessRuleException|HttpExceptionInterface $e) {
                $failed[] = ['id' => $ulid, 'reason' => $e->getMessage()];
            }
        }

        return ['processed' => $processed, 'failed' => $failed];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function one(Business $business, User $actor, string $action, Entry $entry, ?Book $target, array $params, ?string $ip): void
    {
        $verb = $action === 'delete' ? 'delete' : 'update';
        $book = Book::query()->forBusiness($business)->find($entry->book_id);

        if ($book === null || ! $this->access->canAccessBook($actor, $business, $book) || ! $this->access->canModifyEntry($actor, $business, $entry, $verb)) {
            throw new BusinessRuleException('forbidden', 'You cannot change this entry.');
        }

        match ($action) {
            'delete' => $this->entries->delete($business, $actor, $entry, $ip),
            'move' => $this->entries->move($business, $actor, $entry, $target ?? $book, $ip),
            'copy' => $this->entries->copy($business, $actor, $entry, $target ?? $book, $ip),
            'set_category' => $this->entries->update($business, $actor, $entry, ['category_id' => $params['category_id'] ?? null], $entry->version, $ip),
            'set_payment_mode' => $this->entries->update($business, $actor, $entry, ['payment_mode_id' => $params['payment_mode_id'] ?? null], $entry->version, $ip),
            'set_tax_code' => $this->setTaxCode($business, $actor, $entry, $params, $ip),
            'add_tag' => $this->addTag($business, $actor, $entry, $params, $ip),
            default => throw new BusinessRuleException('unknown_action', 'Unknown action.'),
        };
    }

    /** @param array<string, mixed> $params */
    private function setTaxCode(Business $business, User $actor, Entry $entry, array $params, ?string $ip): void
    {
        // The tax split depends on the amount, so it is sent again: the gross amount stays the same, only the split changes.
        $account = MoneyAccount::query()->forBusiness($business)->findOrFail($entry->account_id);
        $amount = (new Money($entry->amount_minor, Currency::of($account->currency)))->toDecimalString();
        $this->entries->update($business, $actor, $entry, [
            'tax_code_id' => $params['tax_code_id'] ?? null, 'amount' => $amount, 'amount_includes_tax' => true,
        ], $entry->version, $ip);
    }

    /** @param array<string, mixed> $params */
    private function addTag(Business $business, User $actor, Entry $entry, array $params, ?string $ip): void
    {
        $tag = (string) ($params['tag_id'] ?? '');
        $existing = $entry->tags()->pluck('tags.ulid')->all();

        if ($tag === '') {
            throw ValidationException::withMessages(['tag_id' => 'Choose a tag.']);
        }

        $this->entries->update($business, $actor, $entry, ['tag_ids' => array_values(array_unique([...$existing, $tag]))], $entry->version, $ip);
    }
}
