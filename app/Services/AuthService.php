<?php

namespace App\Services;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Exceptions\TwoFactorAuthenticationRequired;
use App\Models\MagicLink;
use App\Models\User;
use App\Notifications\MagicLinkNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Single source of truth for authentication logic. Every /api/v1/auth/*
 * endpoint — used identically by the React admin and Flutter — is a thin
 * controller wrapper around a method here. See the build plan, Section 2.
 */
class AuthService
{
    public function __construct(
        private readonly CreateNewUser $userCreator,
        private readonly ResetUserPassword $passwordResetter,
    ) {}

    /**
     * A bcrypt hash with no known matching plaintext. Comparing against this
     * when no user is found keeps a "no such account" failure exactly as
     * slow as a "wrong password" failure, so response timing can't be used
     * to enumerate registered emails (Section 6.9).
     */
    private const DUMMY_HASH = '$2y$12$dLC/tTSYwjNzOToJvLCsS.nY/SBKsi3DBMHGQAG.W41FOK4NGuAd6';

    /**
     * Verify credentials and account status for a login attempt.
     *
     * @throws ValidationException If the credentials are invalid or the account is not allowed to sign in.
     * @throws TwoFactorAuthenticationRequired If the account has two-factor authentication confirmed.
     */
    public function attempt(string $email, string $password): User
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            Hash::check($password, self::DUMMY_HASH);

            $this->throwInvalidCredentials();
        }

        if (! Hash::check($password, $user->password)) {
            $this->throwInvalidCredentials();
        }

        if (! $user->status->canSignIn()) {
            throw ValidationException::withMessages([
                'email' => [$user->status->blockedSignInMessage()],
            ]);
        }

        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            throw new TwoFactorAuthenticationRequired($user);
        }

        return $user;
    }

    /**
     * Validate and create a new user account, using Fortify's registration
     * Action headlessly (Section 2) — the same validation/creation logic the
     * (now-unused) Fortify registration route used to run.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException If the input fails validation.
     */
    public function register(array $input, bool $verifyEmail = false): User
    {
        if (config('fortify.lowercase_usernames') && isset($input[Fortify::username()])) {
            $input[Fortify::username()] = Str::lower($input[Fortify::username()]);
        }

        $user = $this->userCreator->create($input);

        // CreateNewUser::create() doesn't set `status`, so the in-memory
        // model doesn't yet reflect the users.status column default.
        $user->refresh();

        // Marked verified *before* Registered fires — Laravel's built-in
        // SendEmailVerificationNotification listener only sends when
        // `! $user->hasVerifiedEmail()`, so this is what actually skips the
        // email rather than a separate "don't send" flag to thread through.
        if ($verifyEmail) {
            $user->markEmailAsVerified();
        }

        event(new Registered($user));

        return $user;
    }

    /**
     * Send a new verification notification, unless the email is already verified.
     */
    public function resendEmailVerificationNotification(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $user->sendEmailVerificationNotification();

        return true;
    }

    /**
     * Mark the user's email as verified, unless it already is.
     *
     * Signature/id/hash validation happens in VerifyEmailRequest — this only
     * runs once the request is already authorized.
     */
    public function verifyEmail(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $user->markEmailAsVerified();

        event(new Verified($user));

        return true;
    }

    /**
     * Send a password reset link, if an account exists for the given email.
     *
     * Deliberately doesn't reveal whether the email exists (Section 6.9) —
     * the caller always gets the same response either way.
     */
    public function sendPasswordResetLink(string $email): void
    {
        if (config('fortify.lowercase_usernames')) {
            $email = Str::lower($email);
        }

        Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $email]);
    }

    /**
     * Complete a password reset using Fortify's ResetUserPassword action
     * headlessly (Section 2) — the same validation/reset logic the
     * (now-unused) Fortify reset-password route used to run.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException If the token/email pair is invalid or expired.
     */
    public function resetPassword(array $input): void
    {
        if (config('fortify.lowercase_usernames')) {
            $input['email'] = Str::lower($input['email']);
        }

        $status = Password::broker(config('fortify.passwords'))->reset(
            Arr::only($input, ['email', 'password', 'password_confirmation', 'token']),
            function (User $user) use ($input): void {
                $this->passwordResetter->reset($user, $input);

                $user->setRememberToken(Str::random(60));
                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [trans($status)],
            ]);
        }
    }

    /**
     * Confirm the given user's current password, for step-up auth before
     * sensitive actions (Section 6.9). Mirrors the (now-unused) Fortify
     * confirm-password route's own credential check.
     */
    public function confirmPassword(User $user, string $password): bool
    {
        return Auth::guard('web')->validate([
            'email' => $user->email,
            'password' => $password,
        ]);
    }

    /**
     * Send a single-use, short-lived sign-in link, if an account exists for
     * the given email.
     *
     * Deliberately doesn't reveal whether the email exists (Section 6.9) —
     * the caller always gets the same response either way.
     */
    public function sendMagicLink(string $email): void
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            return;
        }

        $token = Str::random(64);

        $magicLink = MagicLink::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(15),
        ]);

        $user->notify(new MagicLinkNotification(
            URL::route('magic-link.login', ['id' => $magicLink->id, 'token' => $token]),
        ));
    }

    /**
     * Verify and consume a magic link token, returning the user it belongs
     * to. A link can only ever complete once.
     *
     * @throws ValidationException If the link is invalid, expired, already used, or the account can't sign in.
     */
    public function completeMagicLink(int $id, string $token): User
    {
        $magicLink = MagicLink::find($id);

        if (! $magicLink || ! hash_equals($magicLink->token_hash, hash('sha256', $token)) || ! $magicLink->isValid()) {
            throw ValidationException::withMessages([
                'token' => ['This sign-in link is invalid or has expired.'],
            ]);
        }

        $user = $magicLink->user;

        if (! $user->status->canSignIn()) {
            throw ValidationException::withMessages([
                'token' => [$user->status->blockedSignInMessage()],
            ]);
        }

        $magicLink->forceFill(['used_at' => now()])->save();

        return $user;
    }

    private function throwInvalidCredentials(): never
    {
        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }
}
