<?php

namespace App\Enums;

use App\Services\Businesses\TeamRoles;
use Illuminate\Support\Str;

/**
 * A person's role inside one business. The role is one of the system roles marked as a "team role"
 * on the Roles & Permissions page (the six built-in ones, plus any an admin creates), so the
 * name is open-ended; the built-in names are constants for the few places that treat them specially.
 */
final class BusinessRole
{
    public const PRIMARY_ADMIN = 'primary_admin';

    public const ADMIN = 'admin';

    public const ACCOUNTANT = 'accountant';

    public const BOOKKEEPER = 'bookkeeper';

    public const EMPLOYEE = 'employee';

    public const VIEWER = 'viewer';

    public const FIELD_STAFF = 'field_staff';

    public const BUILT_IN = [self::PRIMARY_ADMIN, self::ADMIN, self::ACCOUNTANT, self::BOOKKEEPER, self::EMPLOYEE, self::VIEWER, self::FIELD_STAFF];

    public function __construct(public readonly string $value) {}

    public static function from(string $value): self
    {
        return new self($value);
    }

    public static function tryFrom(?string $value): ?self
    {
        return $value === null || $value === '' ? null : new self($value);
    }

    public function is(string ...$names): bool
    {
        return in_array($this->value, $names, true);
    }

    /** The owner role cannot be handed out through an invitation or a role change (use ownership transfer). */
    public function isAssignable(): bool
    {
        return $this->value !== self::PRIMARY_ADMIN && TeamRoles::exists($this->value);
    }

    public function label(): string
    {
        return TeamRoles::label($this->value) ?? Str::headline($this->value);
    }

    /** @return list<string> Names that may be given to a member or put in an invitation. */
    public static function assignableValues(): array
    {
        return array_values(array_filter(TeamRoles::names(), fn (string $n): bool => $n !== self::PRIMARY_ADMIN));
    }
}
