<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int $user_id
 * @property string $amount
 * @property string $currency
 * @property string $description
 * @property string $paid_from own_pocket|company
 * @property string $status recorded|owed|reimbursed
 */
class FieldExpense extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['spent_at' => 'datetime', 'reimbursed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
