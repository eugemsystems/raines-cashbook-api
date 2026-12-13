<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\Security\NewDeviceLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Build plan Section 6.10 — fires only for a login from an IP/device this
 * user hasn't been seen on before, never on every login (otherwise it
 * trains users to ignore it). Called from both the session-login path
 * (LoginNotificationSubscriber, listening for every `Auth::login()` call
 * regardless of which controller made it — password, 2FA, magic link,
 * social, passkey) and the bearer-token path (RespondsWithSessionOrToken),
 * since those are the two places a login actually completes.
 */
class LoginNotificationService
{
    public function __construct(private readonly SessionService $sessions) {}

    public function notifyIfNewDevice(User $user, Request $request): void
    {
        // The sign-in that comes with creating the account is not news to anyone.
        if ($user->wasRecentlyCreated) {
            return;
        }

        $ip = $request->ip();
        $userAgent = $request->userAgent();

        $seenBefore = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('ip_address', $ip)
            ->exists()
            || $user->tokens()->where('name', $userAgent ?? 'api')->exists();

        if ($seenBefore) {
            return;
        }

        $user->notify(new NewDeviceLogin($this->sessions->describeDevice($userAgent), $ip, now()));
    }
}
