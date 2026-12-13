<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithSessionOrToken;
use App\Http\Controllers\Controller;
use App\Rules\Recaptcha;
use App\Services\AuthService;
use App\Services\Businesses\BusinessInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    use RespondsWithSessionOrToken;

    /**
     * Invitation-only account creation. There is no public sign-up: a person can create their own account only to
     * accept a team invitation, and only with the email address the invitation was sent to. Everyone else is added
     * by an administrator.
     *
     * Validation and creation are delegated to Fortify's CreateNewUser action, called headlessly from AuthService.
     */
    public function __invoke(Request $request, AuthService $authService, BusinessInvitationService $invitations): JsonResponse
    {
        $request->validate([
            'invitation_token' => ['required', 'string', 'max:200'],
            'recaptcha_token' => [
                Rule::requiredIf(fn (): bool => filled(config('services.recaptcha.secret_key'))),
                new Recaptcha,
            ],
        ]);

        $invitation = $invitations->findPendingByToken((string) $request->input('invitation_token'));

        if ($invitation === null || Str::lower((string) $request->input('email')) !== $invitation->email) {
            throw ValidationException::withMessages(['email' => 'Accounts are created by invitation only. Use the email address the invitation was sent to.']);
        }

        // The invitation proved the person owns this mailbox, so the address starts verified.
        $user = $authService->register($request->all(), verifyEmail: true);

        return $this->respondWithSessionOrToken($request, $user);
    }
}
