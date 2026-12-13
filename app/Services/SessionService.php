<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Manage my logged-in devices" (Section 6.6/11) — a single list spanning
 * both session-cookie logins (the sessions table) and bearer tokens
 * (Sanctum's personal_access_tokens), since both are just "a device this
 * user is signed in on" from the account owner's point of view.
 */
class SessionService
{
    /**
     * @return Collection<int, array{id: string, type: string, device: mixed, ip_address: mixed, last_active_at: mixed, is_current: bool}>
     */
    public function listFor(User $user, ?string $currentSessionId, ?int $currentTokenId): Collection
    {
        $sessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->get()
            ->map(fn ($row): array => [
                'id' => "web:{$row->id}",
                'type' => 'web',
                'device' => $this->describeDevice($row->user_agent),
                'ip_address' => $row->ip_address,
                'last_active_at' => Carbon::createFromTimestamp($row->last_activity),
                'is_current' => $row->id === $currentSessionId,
            ]);

        $tokens = $user->tokens()
            ->get()
            ->map(fn ($token): array => [
                'id' => "token:{$token->id}",
                'type' => 'token',
                'device' => $token->name,
                'ip_address' => null,
                'last_active_at' => $token->last_used_at ?? $token->created_at,
                'is_current' => $token->id === $currentTokenId,
            ]);

        return $sessions->concat($tokens)
            ->sortByDesc(fn (array $entry) => $entry['last_active_at'])
            ->values();
    }

    /**
     * Revoke a single session or token, scoped to this user (an id from
     * another user's list is silently a no-op, not a 500).
     */
    public function revoke(User $user, string $id): void
    {
        [$type, $value] = array_pad(explode(':', $id, 2), 2, null);

        match ($type) {
            'web' => DB::table('sessions')->where('user_id', $user->id)->where('id', $value)->delete(),
            'token' => $user->tokens()->where('id', $value)->delete(),
            default => null,
        };
    }

    /**
     * "Log out everywhere else" — keeps the session/token the caller is
     * currently using, revokes every other one.
     */
    public function revokeOthers(User $user, ?string $currentSessionId, ?int $currentTokenId): void
    {
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($currentSessionId, fn ($query) => $query->where('id', '!=', $currentSessionId))
            ->delete();

        $user->tokens()
            ->when($currentTokenId, fn ($query) => $query->where('id', '!=', $currentTokenId))
            ->delete();
    }

    /**
     * Force-logout a user everywhere — every web session and every bearer
     * token, no "current session" exception (Section 6.11's admin
     * "revoke sessions" action; the admin performing this isn't the user
     * being signed out, so unlike revokeOthers() there's nothing to keep).
     */
    public function revokeAll(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $user->tokens()->delete();
    }

    /**
     * Build plan Section 6.6 — called before a new session/token is
     * created, not after: the `sessions` table row for a stateful login
     * isn't actually persisted until the request's terminate() phase, so
     * counting "existing" entries can only ever mean "before this one".
     * If that pre-login count is already at the configured max, revokes
     * just enough of the oldest entries to leave room for the incoming one.
     */
    public function enforceConcurrentLimit(User $user): void
    {
        $max = (int) (Setting::get('security.max_concurrent_sessions') ?? 0);

        if ($max <= 0) {
            return;
        }

        $existing = $this->listFor($user, null, null);

        if ($existing->count() < $max) {
            return;
        }

        foreach ($existing->slice($max - 1) as $entry) {
            $this->revoke($user, $entry['id']);
        }
    }

    public function describeDevice(?string $userAgent): string
    {
        if (! $userAgent) {
            return 'Unknown device';
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Unknown browser',
        };

        $os = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return "{$browser} on {$os}";
    }
}
