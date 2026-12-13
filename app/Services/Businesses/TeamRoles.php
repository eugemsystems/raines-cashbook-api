<?php

namespace App\Services\Businesses;

use App\Enums\BusinessRole;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The roles a business can give its members. They are ordinary roles on the Roles & Permissions page
 * with "team role" switched on, carrying the list of business actions (capabilities) they allow.
 * Read once and remembered, so checking what a member may do never queries the database.
 */
class TeamRoles
{
    private const KEY = 'team_roles';

    /** Business actions are stored as system permissions named `businesses.member.<capability>` (dots in the capability become underscores). */
    public const PREFIX = 'businesses.member.';

    /** @var array<string, array{label: string, capabilities: list<string>}>|null */
    private const MEMO = 'team_roles.memo';

    /** @return array<string, array{label: string, capabilities: list<string>}> */
    public static function all(): array
    {
        // Remembered on the app container (not a static), so each request or test starts clean.
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }

        $all = Cache::rememberForever(self::KEY, function (): array {
            $roles = [];

            if (Schema::hasTable('roles')) {
                Role::query()->with('permissions')->orderBy('id')->get()->each(function (Role $r) use (&$roles): void {
                    $caps = $r->permissions->pluck('name')
                        ->filter(fn (string $n): bool => str_starts_with($n, self::PREFIX))
                        ->map(fn (string $n): string => self::capabilityFor($n))->values()->all();

                    // Only a role that grants something to members is a team role.
                    if ($caps !== []) {
                        $roles[$r->name] = ['label' => Str::headline($r->name), 'capabilities' => $caps];
                    }
                });
            }

            // Built-in roles that have not been saved to the database yet still work from the default matrix.
            foreach (BusinessRole::BUILT_IN as $name) {
                $roles[$name] ??= ['label' => Str::headline($name), 'capabilities' => array_values(config('business_permissions.roles.'.$name, []))];
            }

            return $roles;
        });

        app()->instance(self::MEMO, $all);

        return $all;
    }

    /** The system permission that stands for a business capability. */
    public static function permissionFor(string $capability): string
    {
        return self::PREFIX.str_replace('.', '_', $capability);
    }

    /** The business capability a system permission stands for. */
    public static function capabilityFor(string $permission): string
    {
        $flat = substr($permission, strlen(self::PREFIX));
        static $map = null;
        $map ??= collect(config('business_permissions.catalog', []))->keys()->mapWithKeys(fn (string $c): array => [str_replace('.', '_', $c) => $c])->all();

        return $map[$flat] ?? $flat;
    }

    /** Forget what is remembered (call after a team role is created, changed or removed). */
    public static function forget(): void
    {
        app()->forgetInstance(self::MEMO);
        Cache::forget(self::KEY);
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    public static function label(string $name): ?string
    {
        return self::all()[$name]['label'] ?? null;
    }

    /** @return list<string> */
    public static function capabilities(string $name): array
    {
        return self::all()[$name]['capabilities'] ?? [];
    }
}
