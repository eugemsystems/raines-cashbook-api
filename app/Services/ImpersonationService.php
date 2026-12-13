<?php

namespace App\Services;

use App\ImpersonationMode;
use App\Models\ImpersonationLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The act-as / helpdesk delegation flow (build plan Section 6.5) — a
 * session-only feature, exactly like the React admin's own login (Section
 * 2's stateful branch). There's no bearer-token equivalent because
 * impersonation only makes sense for a human operator driving the admin UI.
 */
class ImpersonationService
{
    private const SESSION_KEY = 'impersonation';

    public function start(Request $request, User $admin, User $target, ImpersonationMode $mode, string $reason): ImpersonationLog
    {
        if (! $request->hasSession()) {
            throw ValidationException::withMessages([
                'user' => ['Impersonation is only available from the web admin, not a bearer-token client.'],
            ]);
        }

        if ($admin->is($target)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot impersonate yourself.'],
            ]);
        }

        if (! $target->hasVerifiedEmail()) {
            // The `verified` middleware would redirect straight to the
            // verify-email screen on the very next protected page, which
            // renders under the guest auth layout — no ImpersonationBanner,
            // no way back, since only the account owner can complete
            // verification. Block it here instead of getting stuck there.
            throw ValidationException::withMessages([
                'user' => ['This account has not verified its email yet, so it cannot be impersonated.'],
            ]);
        }

        if ($this->isImpersonating($request)) {
            throw ValidationException::withMessages([
                'user' => ['Stop your current impersonation session before starting another.'],
            ]);
        }

        $log = ImpersonationLog::create([
            'impersonator_id' => $admin->id,
            'impersonator_name' => $admin->name,
            'impersonator_email' => $admin->email,
            'target_id' => $target->id,
            'target_name' => $target->name,
            'target_email' => $target->email,
            'mode' => $mode,
            'reason' => $reason,
            'started_at' => now(),
        ]);

        $request->session()->put(self::SESSION_KEY, [
            'log_id' => $log->id,
            'impersonator_id' => $admin->id,
            'mode' => $mode->value,
        ]);

        Auth::guard('web')->login($target);
        $request->session()->regenerate();

        return $log;
    }

    /**
     * Ends the impersonation session and returns the original admin, so the
     * caller can log them back in — or null if no impersonation was active.
     */
    public function stop(Request $request): ?User
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (! $state) {
            return null;
        }

        ImpersonationLog::whereKey($state['log_id'])->update(['ended_at' => now()]);

        $admin = User::find((int) $state['impersonator_id']);

        $request->session()->forget(self::SESSION_KEY);

        if ($admin) {
            Auth::guard('web')->login($admin);
            $request->session()->regenerate();
        }

        return $admin;
    }

    public function isImpersonating(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::SESSION_KEY);
    }

    public function mode(Request $request): ?ImpersonationMode
    {
        $mode = $request->hasSession() ? $request->session()->get(self::SESSION_KEY.'.mode') : null;

        return $mode ? ImpersonationMode::from($mode) : null;
    }

    /**
     * @return array{id: int, name: string, email: string}|null
     */
    public function impersonator(Request $request): ?array
    {
        if (! $this->isImpersonating($request)) {
            return null;
        }

        $admin = User::find((int) $request->session()->get(self::SESSION_KEY.'.impersonator_id'));

        return $admin ? ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email] : null;
    }
}
