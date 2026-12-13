<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One allowed IP or CIDR range for the admin panel (build plan Section
 * 6.7). See EnsureIpIsAllowlisted and IpAllowlistService for how the table
 * as a whole is enforced — fail-open when empty.
 *
 * @property int $id
 * @property string $cidr
 * @property string|null $label
 * @property int $created_by_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['cidr', 'label', 'created_by_id'])]
class IpAllowlistEntry extends Model
{
    use SoftDeletes;

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id')->withTrashed();
    }
}
