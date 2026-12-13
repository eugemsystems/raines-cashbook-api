<?php

namespace App\Services\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookService
{
    /** Chips offered when naming a new book. */
    public const SUGGESTIONS = ['Daily Cash', 'Monthly Expenses', 'Sales', 'Purchases', 'Salaries', 'Petty Cash', 'Project Budget', 'Personal'];

    /** Duplicating with entries is synchronous, so it is capped; larger books need the queued path (later phase). */
    private const MAX_DUPLICATE_ENTRIES = 5000;

    public function __construct(private readonly EntryService $entries) {}

    /** `$currency` must be one the business works in (its main currency or a ticked extra one); null = the main one. */
    public function create(Business $business, User $actor, string $name, ?string $description = null, ?string $currency = null): Book
    {
        $this->assertNameFree($business, $name);
        $currency = $this->currencyFor($business, $currency);

        $book = Book::create([
            'business_id' => $business->id,
            'currency' => $currency,
            'name' => trim($name),
            'description' => $description,
            'created_by' => $actor->id,
        ])->refresh();
        $this->log('book.created', $book, [], $actor);

        return $book;
    }

    public function update(Business $business, Book $book, ?string $name, ?string $description, bool $hasDescription, ?string $currency = null, ?array $settings = null): Book
    {
        if ($currency !== null && strtoupper($currency) !== $book->currencyCode($business)) {
            if (Entry::query()->where('book_id', $book->id)->withTrashed()->exists()) {
                throw new BusinessRuleException('currency_locked', 'This cashbook already has entries, so its currency cannot change. Create a new cashbook for the other currency.');
            }

            $book->currency = $this->currencyFor($business, $currency);
        }

        if ($settings !== null) {
            $book->settings = array_merge($book->settings ?? [], $settings);
        }

        if ($name !== null && mb_strtolower(trim($name)) !== mb_strtolower($book->name)) {
            $this->assertNameFree($business, $name, $book);
            $book->name = trim($name);
        }

        if ($hasDescription) {
            $book->description = $description;
        }

        $renamed = $book->isDirty('name') ? ['old_name' => $book->getOriginal('name')] : [];
        $book->save();
        $this->log('book.updated', $book, $renamed);

        return $book;
    }

    public function archive(Book $book, bool $archived): Book
    {
        $book->archived_at = $archived ? now() : null;
        $book->save();
        $this->log($archived ? 'book.archived' : 'book.unarchived', $book);

        return $book;
    }

    public function delete(Book $book): void
    {
        $book->delete();
        $this->log('book.deleted', $book);
    }

    /**
     * Records a change to a cashbook in the audit log, under the business.
     *
     * @param  array<string, mixed>  $extra
     */
    private function log(string $event, Book $book, array $extra = [], ?User $actor = null): void
    {
        $actor ??= auth()->user() instanceof User ? auth()->user() : null;
        $business = Business::query()->find($book->business_id);
        app(AuditLogService::class)->record($event, $actor, $business, array_filter(['book' => $book->ulid, 'name' => $book->name, ...$extra], fn ($v) => $v !== null), request()->ip());
    }

    public function duplicate(Business $business, User $actor, Book $source, string $name, bool $withEntries, ?string $ip = null): Book
    {
        $this->assertNameFree($business, $name);

        if ($withEntries && $source->cached_entries_count > self::MAX_DUPLICATE_ENTRIES) {
            throw new BusinessRuleException('book_too_large', 'This book is too large to duplicate with its entries. Duplicate it without entries and copy what you need.');
        }

        return DB::transaction(function () use ($business, $actor, $source, $name, $withEntries, $ip): Book {
            $copy = Book::create([
                'business_id' => $business->id,
                'currency' => $source->currencyCode($business),
                'name' => trim($name),
                'description' => $source->description,
                'settings' => $source->settings,
                'created_by' => $actor->id,
            ]);

            if ($withEntries) {
                Entry::query()->forBusiness($business)->where('book_id', $source->id)->where('transfer_id', null)
                    ->orderBy('id')->lazyById(500)->each(fn (Entry $entry) => $this->entries->copy($business, $actor, $entry, $copy, $ip));
            }

            $this->log('book.duplicated', $copy, ['from' => $source->name], $actor);

            return $copy;
        });
    }

    /**
     * Replaces who may use the book. Only active members of THIS business can be added.
     *
     * @param  list<array{user_id: string, role: string, can_view_totals?: bool}>  $members
     */
    public function setMembers(Business $business, Book $book, array $members): void
    {
        $users = User::query()->whereIn('ulid', array_column($members, 'user_id'))->get()->keyBy('ulid');
        $active = BusinessMember::query()->where('business_id', $business->id)->where('status', 'active')
            ->whereIn('user_id', $users->pluck('id'))->pluck('user_id')->all();

        $rows = [];

        foreach ($members as $i => $member) {
            $user = $users->get($member['user_id']);

            if ($user === null || ! in_array($user->id, $active, true)) {
                throw ValidationException::withMessages(["members.{$i}.user_id" => 'That person is not a member of this business.']);
            }

            $rows[] = ['user_id' => $user->id, 'role' => $member['role'], 'can_view_totals' => (bool) ($member['can_view_totals'] ?? false)];
        }

        DB::transaction(function () use ($book, $rows): void {
            BookMember::query()->where('book_id', $book->id)->delete();
            \App\Services\Businesses\BusinessAccess::forget($book->business_id);

            foreach ($rows as $row) {
                BookMember::create($row + ['book_id' => $book->id]);
            }
        });
    }

    /** A currency the business works in; anything else is refused with a pointer to Business Settings. */
    private function currencyFor(Business $business, ?string $currency): string
    {
        $code = strtoupper(trim((string) ($currency ?: $business->currency)));

        if (! in_array($code, $business->currencies(), true)) {
            throw ValidationException::withMessages(['currency' => "Add {$code} under Other currencies used in Business Settings first."]);
        }

        return $code;
    }

    private function assertNameFree(Business $business, string $name, ?Book $except = null): void
    {
        $taken = Book::query()->forBusiness($business)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have a book with that name.']);
        }
    }
}
