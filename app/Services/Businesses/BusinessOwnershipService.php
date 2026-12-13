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
use Illuminate\Support\Facades\DB;

class BusinessOwnershipService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Hand the business to an existing Admin; the previous Primary Admin becomes an Admin.
     *
     * @throws BusinessRuleException
     */
    public function transfer(Business $business, User $from, string $targetUserUlid): Business
    {
        DB::transaction(function () use ($business, $from, $targetUserUlid): void {
            Business::query()->whereKey($business->id)->lockForUpdate()->first();

            $current = BusinessMember::query()
                ->where('business_id', $business->id)->where('user_id', $from->id)
                ->where('role', BusinessRole::PRIMARY_ADMIN)
                ->where('status', MemberStatus::Active->value)->first();

            if ($current === null) {
                throw new BusinessRuleException('not_primary_admin', 'Only the Primary Admin can transfer ownership.');
            }

            $target = BusinessMember::query()
                ->where('business_id', $business->id)
                ->where('role', BusinessRole::ADMIN)
                ->where('status', MemberStatus::Active->value)
                ->whereHas('user', fn ($q) => $q->where('ulid', $targetUserUlid))
                ->first();

            if ($target === null) {
                throw new BusinessRuleException('target_not_admin', 'Ownership can only be transferred to an existing Admin of this business.');
            }

            // Demote first: the database allows only one live primary_admin per business.
            $current->forceFill(['role' => BusinessRole::ADMIN])->save();
            $target->forceFill(['role' => BusinessRole::PRIMARY_ADMIN])->save();
            $business->forceFill(['owner_id' => $target->user_id])->save();
        });

        $business->refresh();
        $newOwner = $business->owner;

        $this->audit->record('business.ownership.transferred', $from, $business, ['to_user_id' => $newOwner->id]);
        $from->notify(new BusinessNoticeNotification("Ownership of {$business->name} transferred", "You are now an Admin of {$business->name}; {$newOwner->name} is the Primary Admin."));
        $newOwner->notify(new BusinessNoticeNotification("You now own {$business->name}", "{$from->name} transferred ownership of {$business->name} to you."));

        return $business;
    }
}
