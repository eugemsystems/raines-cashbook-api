<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;

/**
 * The break-glass path when nobody holding `core.users.disable_2fa` is
 * reachable — most pointedly, the only admin losing their own device and
 * recovery codes. Requires server access, which is the point: recovering a
 * second factor should need a factor of its own, not be self-service from
 * the browser.
 */
#[Signature('users:disable-two-factor {email : The user\'s email address}')]
#[Description('Turn off two-factor authentication for a user locked out of their account, e.g. the only admin who lost both their device and recovery codes')]
class DisableUserTwoFactor extends Command
{
    public function handle(TwoFactorAuthenticationService $twoFactor): int
    {
        $user = User::firstWhere('email', $this->argument('email'));

        if (! $user) {
            $this->error("No user found with email [{$this->argument('email')}].");

            return self::FAILURE;
        }

        if (! $user->two_factor_secret) {
            $this->info("[{$user->email}] doesn't have two-factor authentication enabled.");

            return self::SUCCESS;
        }

        if (! confirm("Disable two-factor authentication for [{$user->email}]? They'll be able to sign in with just their password until they set it up again.")) {
            $this->info('Aborted.');

            return self::SUCCESS;
        }

        $twoFactor->disable($user);

        $this->info("Two-factor authentication disabled for [{$user->email}].");

        return self::SUCCESS;
    }
}
