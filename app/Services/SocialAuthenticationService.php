<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;

/**
 * Single source of truth for social login/account linking, mirroring
 * AuthService's role for password-based auth (Section 2).
 */
class SocialAuthenticationService
{
    /**
     * Resolve the user a provider callback belongs to: an existing link,
     * or an existing account matched by verified email (linked in place).
     * Unknown emails are refused: accounts are never created here.
     *
     * @throws ValidationException If the resolved account can't sign in.
     */
    public function findOrCreateUser(string $provider, SocialiteUserContract $socialiteUser): User
    {
        $account = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $socialiteUser->getId())
            ->first();

        if ($account) {
            return $this->assertCanSignIn($account->user);
        }

        $user = User::query()->where('email', $socialiteUser->getEmail())->first();

        if (! $user) {
            // Closed system: nobody can create an account by signing in with a provider. An administrator
            // creates accounts, or a team invitation does.
            throw ValidationException::withMessages(['credential' => 'There is no account for that email address. Ask your administrator to add you.']);
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => $socialiteUser->getId(),
        ]);

        return $this->assertCanSignIn($user);
    }

    /**
     * @return Collection<int, SocialAccount>
     */
    public function linkedAccountsFor(User $user): Collection
    {
        return $user->socialAccounts()->get();
    }

    /**
     * Unlink a social account, unless doing so would leave the user with no
     * way to sign in at all (Section 6.1).
     *
     * An id from another user's list is silently a no-op, not a 404 — same
     * convention as SessionService::revoke().
     *
     * @throws ValidationException If this is the user's only sign-in method.
     */
    public function unlink(User $user, int $socialAccountId): void
    {
        $account = $user->socialAccounts()->find($socialAccountId);

        if (! $account) {
            return;
        }

        if (! $this->hasAnotherSignInMethod($user, $account)) {
            throw ValidationException::withMessages([
                'provider' => ["You can't remove your last sign-in method."],
            ]);
        }

        $account->delete();
    }

    private function hasAnotherSignInMethod(User $user, SocialAccount $excluding): bool
    {
        if (! is_null($user->password)) {
            return true;
        }

        if ($user->socialAccounts()->whereKeyNot($excluding->id)->exists()) {
            return true;
        }

        return $user->passkeys()->exists();
    }

    private function assertCanSignIn(User $user): User
    {
        if (! $user->status->canSignIn()) {
            throw ValidationException::withMessages([
                'provider' => [$user->status->blockedSignInMessage()],
            ]);
        }

        return $user;
    }
}
