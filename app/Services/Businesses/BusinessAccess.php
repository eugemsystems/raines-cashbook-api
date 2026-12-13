<?php

namespace App\Services\Businesses;

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The one place tenant authorization is decided (docs §5.2). Policies and
 * middleware delegate here. Staff/super-admin get NO bypass: a user is a
 * member of a business or they are not.
 *
 */
class BusinessAccess
{
    /** How long a person's access to a business is remembered. Any change to a member bumps the business's version, so a change shows at once. */
    private const TTL = 3600;

    /**
     * Everything needed to decide what this person may do in this business, read once and remembered
     * (cache, not the database): their active membership and the books they were assigned to.
     *
     * @return array{member: array<string, mixed>|null, books: array<int, array<string, mixed>>}
     */
    private function acl(User $user, Business $business): array
    {
        $version = (int) Cache::get(self::versionKey($business->id), 1);

        return Cache::remember("acl:{$business->id}:{$version}:{$user->id}", self::TTL, function () use ($user, $business): array {
            $member = BusinessMember::query()
                ->where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->where('status', MemberStatus::Active->value)
                ->first();

            $books = $member === null ? [] : BookMember::query()
                ->where('user_id', $user->id)
                ->whereIn('book_id', Book::query()->forBusiness($business)->select('id'))
                ->get()->mapWithKeys(fn (BookMember $m): array => [(int) $m->book_id => $m->getAttributes()])->all();

            return ['member' => $member?->getAttributes(), 'books' => $books];
        });
    }

    private static function versionKey(int $businessId): string
    {
        return "acl_v:{$businessId}";
    }

    /** Forget what is remembered about everyone's access in this business (call after any change to its members). */
    public static function forget(int $businessId): void
    {
        Cache::add(self::versionKey($businessId), 1, now()->addYears(5));
        Cache::increment(self::versionKey($businessId));
    }

    public function membership(User $user, Business $business): ?BusinessMember
    {
        $row = $this->acl($user, $business)['member'];

        return $row === null ? null : (new BusinessMember)->newFromBuilder($row);
    }

    public function roleFor(User $user, Business $business): ?BusinessRole
    {
        return $this->membership($user, $business)?->role;
    }

    /**
     * Capability check. With a `$book`, employees are narrowed to the books they are
     * assigned to, and `totals.view` follows the per-book `can_view_totals` toggle.
     */
    public function can(User $user, Business $business, string $capability, ?Book $book = null): bool
    {
        $member = $this->membership($user, $business);
        $role = $member?->role;

        if ($role === null || ! self::roleCan($role, $capability)) {
            if (self::isBookScoped($role) && $capability === 'totals.view' && $book !== null) {
                return $this->bookMembership($user, $business, $book)?->can_view_totals === true;
            }

            return false;
        }

        if ($book === null || ! self::isBookScoped($role)) {
            return true;
        }

        $membership = $this->bookMembership($user, $business, $book);

        return $membership !== null && ($capability !== 'entries.create' || $membership->role !== 'viewer');
    }

    /** Every role except Employee sees all books; an Employee sees only assigned ones. */
    public function canAccessBook(User $user, Business $business, Book $book): bool
    {
        $role = $this->roleFor($user, $business);

        if ($role === null || ! self::roleCan($role, 'books.view') || $book->business_id !== $business->id) {
            return false;
        }

        return ! self::isBookScoped($role) || $this->bookMembership($user, $business, $book) !== null;
    }

    /**
     * Ids of the books this user may see, or null meaning "all of them".
     *
     * @return list<int>|null
     */
    public function visibleBookIds(User $user, Business $business): ?array
    {
        $role = $this->roleFor($user, $business);

        if (! self::isBookScoped($role)) {
            return null;
        }

        return array_values(array_map('intval', array_keys($this->acl($user, $business)['books'])));
    }

    /**
     * May this user change (edit or delete) a given entry? Admins/accountants per the matrix;
     * employees only their own entries inside the edit window.
     */
    public function canModifyEntry(User $user, Business $business, Entry $entry, string $verb): bool
    {
        $role = $this->roleFor($user, $business);

        if ($role === null || $entry->business_id !== $business->id) {
            return false;
        }

        if (self::roleCan($role, "entries.{$verb}.any")) {
            return true;
        }

        if (! self::roleCan($role, "entries.{$verb}.own") || $entry->created_by !== $user->id) {
            return false;
        }

        $hours = (int) config('business_permissions.employee_edit_window_hours', 24);

        return $entry->created_at->greaterThan(now()->subHours($hours));
    }

    private function bookMembership(User $user, Business $business, Book $book): ?BookMember
    {
        $row = $this->acl($user, $business)['books'][$book->id] ?? null;

        return $row === null ? null : (new BookMember)->newFromBuilder($row);
    }

    /** Employees, and any role given "only the cashbooks assigned to them" (`books.scoped`), see just their assigned books. */
    public static function isBookScoped(?BusinessRole $role): bool
    {
        return $role !== null && ($role->is(BusinessRole::EMPLOYEE) || in_array('books.scoped', TeamRoles::capabilities($role->value), true));
    }

    public static function memberCan(BusinessMember $member, string $capability): bool
    {
        return self::roleCan($member->role, $capability);
    }

    /**
     * @return list<string>
     */
    public static function capabilitiesForMember(BusinessRole $role): array
    {
        return self::capabilitiesFor($role);
    }

    public static function roleCan(BusinessRole $role, string $capability): bool
    {
        /** @var list<string> $capabilities */
        $capabilities = TeamRoles::capabilities($role->value);

        return in_array($capability, $capabilities, true);
    }

    /**
     * @return list<string>
     */
    public static function capabilitiesFor(BusinessRole $role): array
    {
        /** @var list<string> $capabilities */
        $capabilities = TeamRoles::capabilities($role->value);

        return $capabilities;
    }
}
