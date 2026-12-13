<?php

namespace App\Services\BankFeeds;

/** The provider refused or failed. `consentExpired` marks the connection expired so the user is asked to re-link. */
class BankFeedFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $consentExpired = false)
    {
        parent::__construct($message);
    }
}
