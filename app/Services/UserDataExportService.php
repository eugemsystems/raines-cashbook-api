<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\SocialAccount;
use App\Models\User;
use Laravel\Passkeys\Passkey;

/**
 * GDPR/CCPA data portability (the "right to access" companion to the
 * account-deletion lifecycle's "right to erasure", UserLifecycleService) —
 * an export of everything the app holds about a user, produced by an admin
 * who holds `core.users.export` (never self-service: not everyone gets to
 * pull a full data dump). Deliberately excludes secrets (password hash, 2FA secret, passkey
 * credential blobs, API tokens) — only what the user themselves could
 * already see across the app's own settings screens.
 */
class UserDataExportService
{
    public function __construct(private readonly SessionService $sessions) {}

    /**
     * @return array<string, mixed>
     */
    public function export(User $user, ?string $currentSessionId, ?int $currentTokenId): array
    {
        return [
            'profile' => [
                'id' => $user->id,
                'ulid' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'job_title' => $user->job_title,
                'bio' => $user->bio,
                'status' => $user->status,
                'email_verified_at' => $user->email_verified_at,
                'two_factor_enabled' => (bool) $user->two_factor_confirmed_at,
                'created_at' => $user->created_at,
            ],
            'roles' => $user->getRoleNames(),
            'social_accounts' => $user->socialAccounts->map(fn (SocialAccount $account): array => [
                'provider' => $account->provider,
                'created_at' => $account->created_at,
            ])->all(),
            'passkeys' => $user->passkeys->map(fn (Passkey $passkey): array => [
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'last_used_at' => $passkey->last_used_at,
                'created_at' => $passkey->created_at,
            ])->all(),
            'device_tokens' => $user->deviceTokens->map(fn (DeviceToken $token): array => [
                'platform' => $token->platform,
                'created_at' => $token->created_at,
            ])->all(),
            'sessions' => $this->sessions->listFor($user, $currentSessionId, $currentTokenId),
            'audit_log' => AuditLog::query()
                ->where('causer_id', $user->id)
                ->orWhere(function ($query) use ($user): void {
                    $query->where('subject_type', $user->getMorphClass())
                        ->where('subject_id', $user->id);
                })
                ->latest('created_at')
                ->get(['event', 'subject_label', 'properties', 'created_at'])
                ->toArray(),
        ];
    }
}
