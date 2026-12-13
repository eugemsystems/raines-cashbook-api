<?php

namespace App\Http\Resources\Api\V1\Todos;

use App\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Todo
 */
class TodoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->getKey();

        return [
            'id' => $this->ulid,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category->value,
            'priority' => $this->priority->value,
            'status' => $this->status->value,
            'is_favorite' => $this->is_favorite,
            'due_date' => $this->due_date?->toDateString(),
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'creator' => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
                'avatar_url' => $this->creator->avatar_path ? Storage::disk('public')->url($this->creator->avatar_path) : null,
            ],
            'assignee' => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
                'avatar_url' => $this->assignee->avatar_path ? Storage::disk('public')->url($this->assignee->avatar_path) : null,
            ] : null,
            'is_creator' => $this->created_by === $userId,
            'is_assignee' => $this->assigned_to === $userId,
        ];
    }
}
