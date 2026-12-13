<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserLifecycleService;
use App\UserStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Build plan Section 6.4 — the other half of the account lifecycle's
 * soft-delete path: once an account (self-deleted or admin-deleted, both
 * going through UserLifecycleService::deactivate()) has sat in the
 * `deactivated` status past the configured grace period, hard-delete it.
 *
 * The audit trail entry for this — like every account lifecycle event —
 * must survive the user row disappearing (Section 8), which AuditLog
 * already guarantees by snapshotting the causer/subject name and email
 * instead of relying on a foreign key.
 */
#[Signature('accounts:purge-deactivated')]
#[Description('Hard-delete accounts that have been deactivated past the configured grace period')]
class PurgeDeactivatedAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(UserLifecycleService $lifecycle, AuditLogService $auditLog): int
    {
        $cutoff = now()->subDays($lifecycle->deletionGracePeriodDays());

        $users = User::onlyTrashed()
            ->where('status', UserStatus::Deactivated)
            ->whereNotNull('deactivated_at')
            ->where('deactivated_at', '<=', $cutoff)
            ->get();

        foreach ($users as $user) {
            $auditLog->record('account.hard_deleted', null, $user, [
                'deactivated_at' => $user->deactivated_at?->toIso8601String(),
            ]);

            $user->forceDelete();
        }

        $this->info("Purged {$users->count()} deactivated account(s).");

        return self::SUCCESS;
    }
}
