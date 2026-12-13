<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\Security\TwoFactorAuthenticationToggled;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

/**
 * Two-factor authentication management (settings/security), as distinct from
 * the login-time challenge in AuthService. Every /api/v1/auth/two-factor-*
 * endpoint is a thin wrapper around a method here — all delegating to
 * Fortify's own Action classes headlessly (Section 2).
 */
class TwoFactorAuthenticationService
{
    public function __construct(
        private readonly EnableTwoFactorAuthentication $enabler,
        private readonly ConfirmTwoFactorAuthentication $confirmer,
        private readonly DisableTwoFactorAuthentication $disabler,
        private readonly GenerateNewRecoveryCodes $recoveryCodeGenerator,
    ) {}

    public function enable(User $user, bool $force = false): void
    {
        ($this->enabler)($user, $force);
    }

    /**
     * @throws ValidationException If the code is invalid.
     */
    public function confirm(User $user, ?string $code): void
    {
        ($this->confirmer)($user, $code);

        $user->notify(new TwoFactorAuthenticationToggled(enabled: true));
    }

    public function disable(User $user): void
    {
        ($this->disabler)($user);

        $user->notify(new TwoFactorAuthenticationToggled(enabled: false));
    }

    /**
     * @return array{svg: string, url: string}|array{}
     */
    public function qrCode(User $user): array
    {
        if (is_null($user->two_factor_secret)) {
            return [];
        }

        return [
            'svg' => $user->twoFactorQrCodeSvg(),
            'url' => $user->twoFactorQrCodeUrl(),
        ];
    }

    public function secretKey(User $user): ?string
    {
        if (is_null($user->two_factor_secret)) {
            return null;
        }

        return Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    }

    /**
     * @return array<int, string>
     */
    public function recoveryCodes(User $user): array
    {
        if (! $user->two_factor_secret || ! $user->two_factor_recovery_codes) {
            return [];
        }

        return $user->recoveryCodes();
    }

    public function generateNewRecoveryCodes(User $user): void
    {
        ($this->recoveryCodeGenerator)($user);
    }
}
