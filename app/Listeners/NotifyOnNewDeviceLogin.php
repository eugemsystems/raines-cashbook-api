<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\LoginNotificationService;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Fires on every `Auth::login()` call regardless of which controller made
 * it — password login, 2FA challenge, magic link, social login, passkey
 * login all converge here (build plan Section 2's "one function" principle
 * applied to session-based logins). The bearer-token path doesn't call
 * `Auth::login()` at all, so it's handled separately in
 * RespondsWithSessionOrToken.
 */
class NotifyOnNewDeviceLogin
{
    public function __construct(
        private readonly LoginNotificationService $notifications,
        private readonly Request $request,
    ) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->notifications->notifyIfNewDevice($event->user, $this->request);
        }
    }
}
