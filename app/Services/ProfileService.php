<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\Security\EmailAddressChanged;
use App\Notifications\Security\PasswordChanged;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Single source of truth for profile management (Section 2) — the same
 * update/avatar endpoints are meant to be called identically by the React
 * admin and a future Flutter app.
 */
class ProfileService
{
    public function __construct(private readonly SessionService $sessions) {}

    /**
     * Update a user's profile fields.
     *
     * Changing the email address un-verifies it — the previous address's
     * verification doesn't carry over to a new, unconfirmed one. Both the
     * old and new address are notified (Section 6.10) — the old address
     * must hear about it even though it's no longer the login email, since
     * that's the standard way to catch an account takeover in progress.
     *
     * @param  array<string, string|null>  $input
     */
    public function update(User $user, array $input): User
    {
        $user->fill($input);

        $emailChanged = $user->isDirty('email');
        $oldEmail = $user->getOriginal('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $notification = new EmailAddressChanged($oldEmail, $user->email);
            Notification::route('mail', $oldEmail)->notify($notification);
            $user->notify($notification);
        }

        return $user;
    }

    /**
     * Change a user's own password (not an admin-triggered reset, which
     * never sets a password directly — see admin/users/{id}/reset-password).
     */
    public function updatePassword(User $user, string $password, Request $request): void
    {
        $user->forceFill(['password' => $password])->save();

        $user->notify(new PasswordChanged(
            $this->sessions->describeDevice($request->userAgent()),
            $request->ip(),
            now(),
        ));
    }

    public function updateAvatar(User $user, UploadedFile $file): string
    {
        $this->deleteStoredAvatar($user);

        $path = $file->store('avatars', 'public');

        throw_if($path === false, RuntimeException::class, 'Could not store the uploaded avatar.');

        $user->forceFill(['avatar_path' => $path])->save();

        return $this->avatarUrl($user);
    }

    public function deleteAvatar(User $user): void
    {
        $this->deleteStoredAvatar($user);

        $user->forceFill(['avatar_path' => null])->save();
    }

    public function avatarUrl(User $user): ?string
    {
        return $user->avatar_path ? Storage::disk('public')->url($user->avatar_path) : null;
    }

    private function deleteStoredAvatar(User $user): void
    {
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
    }
}
