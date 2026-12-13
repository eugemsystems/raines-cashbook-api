<?php

namespace App\Services;

use App\Models\ElevatedRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Just-in-time elevation (build plan Section 6.3) — an admin temporarily
 * lends a user one role's permissions for a bounded window, instead of a
 * permanent role assignment. AppServiceProvider's Gate::before checks
 * elevatedPermissions() live on every request, so revocation and expiry take
 * effect immediately without touching cached roles/permissions.
 */
class ElevationService
{
    private const MAX_DURATION_MINUTES = 480;

    public function __construct(private readonly AuditLogService $auditLog) {}

    public function grant(User $admin, User $target, Role $role, string $reason, int $minutes): ElevatedRole
    {
        if ($role->name === 'super-admin') {
            throw ValidationException::withMessages([
                'role' => ['Full admin cannot be lent — pick a role with the specific permissions needed.'],
            ]);
        }

        // Nobody can lend more than they hold themselves.
        $missing = $role->permissions->pluck('name')->reject(fn (string $name): bool => $admin->can($name));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'role' => ['You cannot lend a role with permissions you do not hold yourself.'],
            ]);
        }

        if ($target->hasRole('super-admin')) {
            throw ValidationException::withMessages([
                'user' => ['This user already has full admin authority — elevation would have no effect.'],
            ]);
        }

        if ($this->hasActiveElevation($target)) {
            throw ValidationException::withMessages([
                'user' => ['This user already has an active elevation.'],
            ]);
        }

        $elevation = ElevatedRole::create([
            'user_id' => $target->id,
            'role_id' => $role->id,
            'granted_by_id' => $admin->id,
            'reason' => $reason,
            'expires_at' => now()->addMinutes(min($minutes, self::MAX_DURATION_MINUTES)),
        ]);

        $this->auditLog->record('admin.elevation.granted', $admin, $target, [
            'role' => $role->name,
            'reason' => $reason,
            'expires_at' => $elevation->expires_at->toIso8601String(),
        ]);

        return $elevation;
    }

    public function revoke(User $admin, ElevatedRole $elevation): void
    {
        if (! $elevation->isActive()) {
            throw ValidationException::withMessages([
                'elevation' => ['This elevation has already ended.'],
            ]);
        }

        $elevation->forceFill(['ended_at' => now(), 'ended_by_id' => $admin->id])->save();

        $this->auditLog->record('admin.elevation.revoked', $admin, $elevation->user);
    }

    /**
     * Closes out every elevation whose window has passed without an early
     * revocation, and records an audit entry for each — called from the
     * scheduled `elevations:expire` command. Not required for
     * authorization correctness (hasActiveElevation() already compares
     * against `expires_at` live), only for tidy bookkeeping and a trail of
     * *when* access lapsed.
     */
    public function expireDue(): int
    {
        $due = ElevatedRole::query()
            ->whereNull('ended_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($due as $elevation) {
            $elevation->forceFill(['ended_at' => now()])->save();

            $this->auditLog->record('system.elevation.expired', null, $elevation->user);
        }

        return $due->count();
    }

    /**
     * The permission names lent to $user by their active elevation (empty
     * when there is none), read live so revocation and expiry apply at once.
     * Privilege-management permissions (`permissions.never_lent`) are
     * withheld, so an elevated user can't raise their own access.
     *
     * @return list<string>
     */
    public function elevatedPermissions(User $user): array
    {
        $elevation = ElevatedRole::query()
            ->where('user_id', $user->id)
            ->whereNotNull('role_id')
            ->whereNull('ended_at')
            ->where('expires_at', '>', now())
            ->with('role.permissions')
            ->first();

        if ($elevation === null || $elevation->role === null || $elevation->role->trashed()) {
            return [];
        }

        $names = [];

        $neverLent = (array) config('permissions.never_lent', []);

        foreach ($elevation->role->permissions as $permission) {
            if (! in_array($permission->name, $neverLent, true)) {
                $names[] = $permission->name;
            }
        }

        return $names;
    }

    public function hasActiveElevation(User $user): bool
    {
        return ElevatedRole::query()
            ->where('user_id', $user->id)
            ->whereNull('ended_at')
            ->where('expires_at', '>', now())
            ->exists();
    }
}
