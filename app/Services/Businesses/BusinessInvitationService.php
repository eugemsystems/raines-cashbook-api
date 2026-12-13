<?php

namespace App\Services\Businesses;

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\BusinessMember;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class BusinessInvitationService
{
    public function __construct(private readonly AuditLogService $audit, private readonly MemberBookAccess $books) {}

    /**
     * @param  list<string>|null  $bookIds
     *
     * @throws BusinessRuleException
     */
    public function invite(Business $business, User $inviter, string $email, BusinessRole $role, ?string $phone = null, ?array $bookIds = null): BusinessInvitation
    {
        if (! $role->isAssignable()) {
            throw new BusinessRuleException('role_not_assignable', 'That role cannot be invited.');
        }

        $email = Str::lower(trim($email));

        $alreadyMember = BusinessMember::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', MemberStatus::Removed->value)
            ->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$email]))
            ->exists();

        if ($alreadyMember) {
            throw new BusinessRuleException('already_member', 'That person is already a member of this business.');
        }

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($business, $inviter, $email, $role, $phone, $bookIds, $token): BusinessInvitation {
            // One live invitation per email: a new one replaces the old.
            BusinessInvitation::query()
                ->where('business_id', $business->id)->where('email', $email)
                ->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return BusinessInvitation::create([
                'business_id' => $business->id,
                'email' => $email,
                'phone' => $phone,
                'role' => $role,
                'book_ids' => $bookIds,
                'token_hash' => BusinessInvitation::hashToken($token),
                'expires_at' => now()->addDays((int) config('business_permissions.invitation_ttl_days', 7)),
                'invited_by' => $inviter->id,
            ]);
        });

        $this->send($business, $invitation, $token, $inviter);
        $this->audit->record('business.invitation.created', $inviter, $business, ['email' => $email, 'role' => $role->value]);

        return $invitation;
    }

    /** New token + fresh expiry; the old link stops working. */
    public function resend(BusinessInvitation $invitation, User $actor): BusinessInvitation
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw new BusinessRuleException('invitation_closed', 'That invitation can no longer be resent.');
        }

        $token = Str::random(48);
        $invitation->forceFill([
            'token_hash' => BusinessInvitation::hashToken($token),
            'expires_at' => now()->addDays((int) config('business_permissions.invitation_ttl_days', 7)),
        ])->save();

        $this->send($invitation->business, $invitation, $token, $actor);

        return $invitation;
    }

    public function revoke(BusinessInvitation $invitation, User $actor): void
    {
        if ($invitation->accepted_at !== null) {
            throw new BusinessRuleException('invitation_closed', 'That invitation was already accepted.');
        }

        $invitation->forceFill(['revoked_at' => $invitation->revoked_at ?? now()])->save();
        $this->audit->record('business.invitation.revoked', $actor, $invitation->business, ['email' => $invitation->email]);
    }

    public function findPendingByToken(string $token): ?BusinessInvitation
    {
        $invitation = BusinessInvitation::query()
            ->where('token_hash', BusinessInvitation::hashToken($token))
            ->with('business')
            ->first();

        return $invitation !== null && $invitation->isPending() && $invitation->business !== null ? $invitation : null;
    }

    /**
     * The signed-in user joins. The token proves possession of the email, and the
     * account's email must match the invited one so a leaked link is not enough.
     *
     * @throws BusinessRuleException
     */
    public function accept(User $user, string $token): BusinessMember
    {
        $member = DB::transaction(function () use ($user, $token): BusinessMember {
            $invitation = BusinessInvitation::query()
                ->where('token_hash', BusinessInvitation::hashToken($token))
                ->lockForUpdate()->first();

            if ($invitation === null || ! $invitation->isPending() || $invitation->business === null) {
                throw new BusinessRuleException('invitation_invalid', 'This invitation is invalid or has expired.');
            }

            if (Str::lower($user->email) !== $invitation->email) {
                throw new BusinessRuleException('invitation_email_mismatch', 'This invitation was sent to a different email address.');
            }

            $member = BusinessMember::query()
                ->where('business_id', $invitation->business_id)->where('user_id', $user->id)->first();

            if ($member !== null && $member->role?->is(BusinessRole::PRIMARY_ADMIN) && $member->status !== MemberStatus::Removed) {
                throw new BusinessRuleException('already_member', 'You already own this business.');
            }

            $attributes = [
                'role' => $invitation->role,
                'status' => MemberStatus::Active,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
                'removed_at' => null,
            ];

            if ($member === null) {
                $member = BusinessMember::create($attributes + ['business_id' => $invitation->business_id, 'user_id' => $user->id]);
            } else {
                $member->forceFill($attributes)->save();
            }

            $invitation->forceFill(['accepted_at' => now()])->save();

            // An Employee sees only the cashbooks they are given; the invitation may name them.
            if (BusinessAccess::isBookScoped($invitation->role) && $invitation->book_ids !== null && $invitation->business !== null) {
                $this->books->grant($invitation->business, $user, array_values(array_filter($invitation->book_ids, 'is_string')));
            }

            if ($user->last_business_id === null) {
                $user->forceFill(['last_business_id' => $invitation->business_id])->saveQuietly();
            }

            return $member;
        });

        $this->audit->record('business.invitation.accepted', $user, $member->business, ['role' => $member->role->value]);

        return $member;
    }

    private function send(Business $business, BusinessInvitation $invitation, string $token, User $inviter): void
    {
        Notification::route('mail', $invitation->email)
            ->notify(new BusinessInvitationNotification($business, $invitation, $token, $inviter->name));
    }
}
