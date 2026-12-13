<?php

namespace App\Models;

use App\TodoCategory;
use App\TodoPriority;
use App\TodoStatus;
use Database\Factories\TodoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A to-do, always created by exactly one user and optionally assigned to
 * another. Both the creator and the assignee may see it and toggle its
 * status/favorite flag — only the creator may edit its details, reassign it
 * or delete it (see the controllers' own `abort_unless` ownership checks;
 * there is no Policy class in this codebase, every other model follows the
 * same inline-check convention).
 *
 * @property int $id
 * @property string $ulid
 * @property int $created_by
 * @property int|null $assigned_to
 * @property string $title
 * @property string|null $description
 * @property TodoCategory $category
 * @property TodoPriority $priority
 * @property TodoStatus $status
 * @property bool $is_favorite
 * @property Carbon|null $due_date
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['title', 'description', 'category', 'priority', 'status', 'is_favorite', 'due_date', 'completed_at', 'assigned_to'])]
class Todo extends Model
{
    /** @use HasFactory<TodoFactory> */
    use HasFactory, HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return [
            'category' => TodoCategory::class,
            'priority' => TodoPriority::class,
            'status' => TodoStatus::class,
            'is_favorite' => 'boolean',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
