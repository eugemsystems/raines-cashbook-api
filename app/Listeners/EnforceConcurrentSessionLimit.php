<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\SessionService;
use Illuminate\Auth\Events\Login;

/**
 * Build plan Section 6.6 — same "every session-based login path at once"
 * reasoning as NotifyOnNewDeviceLogin. The bearer-token path never fires
 * `Auth::login()`, so it's enforced separately in
 * RespondsWithSessionOrToken.
 */
class EnforceConcurrentSessionLimit
{
    public function __construct(private readonly SessionService $sessions) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->sessions->enforceConcurrentLimit($event->user);
        }
    }
}
