<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Laravel's own verification email, sent through the queue — the framework
 * class is synchronous, and an SMTP round-trip must not sit in the web
 * request. Everything else (the signed URL, the wording) is inherited.
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
