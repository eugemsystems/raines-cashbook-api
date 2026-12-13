<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserLifecycleService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Delete the user's profile.
     *
     * Follows the account lifecycle's soft-delete path (Section 6.4) —
     * the identical one an admin-triggered deletion follows (Section 2 —
     * one implementation), not an immediate hard delete. The scheduled
     * accounts:purge-deactivated command hard-deletes it once the
     * configured grace period elapses.
     */
    public function destroy(ProfileDeleteRequest $request, UserLifecycleService $lifecycle, AuditLogService $auditLog): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('super-admin') && ! User::role('super-admin')->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'password' => ['At least one super-admin must remain — assign another user before deleting this account.'],
            ]);
        }

        $lifecycle->deactivate($user);

        $auditLog->record('account.self_deleted', $user, $user, ipAddress: $request->ip());

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
