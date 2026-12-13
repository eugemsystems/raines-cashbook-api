<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Registered as the package's role model (config/permission.php), so every
 * relation spatie builds — a user's roles, a role's permissions — goes
 * through this class. Because of the SoftDeletes scope, a trashed role stops
 * granting anything immediately and is restored (grants intact) by clearing
 * `deleted_at`.
 *
 * @property CarbonImmutable|null $deleted_at
 */
class Role extends SpatieRole
{
    use SoftDeletes;

    /** A team role's capabilities are remembered (see TeamRoles), so removing or restoring a role makes that forget. */
    protected static function booted(): void
    {
        $forget = fn () => \App\Services\Businesses\TeamRoles::forget();

        static::deleted($forget);
        static::restored($forget);
    }
}
