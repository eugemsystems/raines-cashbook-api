<?php

namespace App;

enum UserStatus: string
{
    case PendingVerification = 'pending_verification';
    case Active = 'active';
    case Suspended = 'suspended';
    case Blocked = 'blocked';
    case Deactivated = 'deactivated';

    /**
     * Whether an account in this status may authenticate at all, by any
     * method (password, magic link, social, passkey). Shared by every
     * login path so a suspension/block applies everywhere identically.
     */
    public function canSignIn(): bool
    {
        return in_array($this, [self::Active, self::PendingVerification], true);
    }

    public function blockedSignInMessage(): string
    {
        return match ($this) {
            self::Suspended => 'This account has been suspended. Contact support for help.',
            self::Blocked => 'This account has been blocked.',
            self::Deactivated => 'This account has been deactivated.',
            default => 'This account is not allowed to sign in.',
        };
    }
}
