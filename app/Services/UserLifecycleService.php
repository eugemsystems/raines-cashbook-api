<?php

namespace App\Services;

use App\Models\User;
use App\UserStatus;
use Illuminate\Support\Facades\Config;

/**
 * The account lifecycle's soft-delete path (build plan Section 6.4) — a
 * user deleting their own account and an admin deleting someone else's
 * both land here, so there is exactly one deactivation implementation
 * (Section 2), not two. A scheduled job (PurgeDeactivatedAccounts) later
 * hard-deletes whatever's still deactivated once the configured grace
 * period elapses.
 */
class UserLifecycleService
{
    public function __construct(private readonly SessionService $sessions) {}

    public function deactivate(User $user): void
    {
        $user->forceFill([
            'status' => UserStatus::Deactivated,
            'deactivated_at' => now(),
        ])->save();

        $this->sessions->revokeAll($user);

        // Soft delete: hidden from every normal query and unable to sign in,
        // but recoverable (admin restore) until the purge job force-deletes it.
        $user->delete();
    }

    public function deletionGracePeriodDays(): int
    {
        return (int) Config::get('compliance.deletion_grace_period_days', 30);
    }
}
