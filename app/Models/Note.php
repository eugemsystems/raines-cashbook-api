<?php

namespace App\Models;

use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A personal sticky note. Always owned by exactly one user — there is no
 * sharing — so every read/write is scoped to `user_id` in the controller.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string|null $title
 * @property string|null $body
 * @property string $color
 * @property int $position_x
 * @property int $position_y
 * @property int $z_index
 * @property bool $is_pinned
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['title', 'body', 'color', 'position_x', 'position_y', 'z_index', 'is_pinned'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory, HasUlids;

    /**
     * The bigint `id` stays the primary key; `ulid` is the public identifier.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
