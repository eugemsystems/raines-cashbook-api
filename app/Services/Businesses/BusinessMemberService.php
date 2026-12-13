<?php

namespace App\Services\Businesses;

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use App\Notifications\BusinessNoticeNotification;
use App\Services\AuditLogService;

/** Role/status changes and removals. The Primary Admin row is never touched here (see BusinessOwnershipService). */
class BusinessMemberService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function findByUserUlid(Business $business, string $userUlid): ?BusinessMember
    {
        return BusinessMember::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', MemberStatus::Removed->value)
            ->whereHas('user', fn ($q) => $q->where('ulid', $userUlid))
            ->with('user')
            ->first();
    }

    public function update(BusinessMember $actor, BusinessMember $target, ?BusinessRole $role, ?MemberStatus $status): BusinessMember
    {
        $this->assertManageable($actor, $target);

        if ($role !== null) {
            if (! $role->isAssignable()) {
                throw new BusinessRuleException('role_not_assignable', 'That role cannot be assigned. Use ownership transfer instead.');
            }

            $target->role = $role;
        }

        if ($status !== null) {
            if ($status === MemberStatus::Removed) {
                throw new BusinessRuleException('use_remove', 'Remove the member instead.');
            }

            $target->status = $status;
        }

        $target->save();
        $this->audit->record('business.member.updated', $actor->user, $target->business, [
            'member_user_id' => $target->user_id, 'role' => $target->role->value, 'status' => $target->status->value,
        ]);

        return $target;
    }

    public function remove(BusinessMember $actor, BusinessMember $target): void
    {
        $this->assertManageable($actor, $target);

        $target->forceFill(['status' => MemberStatus::Removed, 'removed_at' => now()])->save();

        User::query()->whereKey($target->user_id)->where('last_business_id', $target->business_id)
            ->update(['last_business_id' => null]);

        $business = $target->business;
        $this->audit->record('business.member.removed', $actor->user, $business, ['member_user_id' => $target->user_id]);
        $target->user->notify(new BusinessNoticeNotification(
            "You were removed from {$business->name}",
            "Your access to {$business->name} has been removed.",
        ));
    }

    private function assertManageable(BusinessMember $actor, BusinessMember $target): void
    {
        if ($target->role?->is(BusinessRole::PRIMARY_ADMIN)) {
            throw new BusinessRuleException('primary_admin_protected', 'The Primary Admin cannot be changed or removed. Transfer ownership first.');
        }

        if ($actor->user_id === $target->user_id) {
            throw new BusinessRuleException('cannot_modify_self', 'You cannot change your own membership.');
        }

        if ($target->role?->is(BusinessRole::ADMIN) && ! $actor->role?->is(BusinessRole::PRIMARY_ADMIN)) {
            throw new BusinessRuleException('admin_protected', 'Only the Primary Admin can change another admin.');
        }
    }
}
