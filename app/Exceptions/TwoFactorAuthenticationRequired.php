<?php

namespace App\Exceptions;

use App\Models\User;
use Exception;

class TwoFactorAuthenticationRequired extends Exception
{
    public function __construct(public readonly User $user)
    {
        parent::__construct('Two-factor authentication is required to complete this login.');
    }
}
