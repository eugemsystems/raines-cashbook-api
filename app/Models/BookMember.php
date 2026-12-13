<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-book access for employees (admins see every book implicitly).
 *
 * @property int $id
 * @property int $book_id
 * @property int $user_id
 * @property string $role admin|data_operator|viewer
 * @property bool $can_view_totals
 */
class BookMember extends Model
{
    protected $guarded = ['id'];

    /** Access is remembered (see BusinessAccess), so a change here must make it forget. */
    protected static function booted(): void
    {
        $forget = function (self $member): void {
            $businessId = Book::query()->withTrashed()->whereKey($member->book_id)->value('business_id');

            if ($businessId !== null) {
                \App\Services\Businesses\BusinessAccess::forget((int) $businessId);
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return ['can_view_totals' => 'boolean'];
    }
}
