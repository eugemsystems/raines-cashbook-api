<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * Every in-app notification is stored via `toMail()`'s array form (see
     * SecurityNotification::toArray()), so `subject`/`introLines`/etc. are
     * always present regardless of which notification class wrote the row.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => class_basename($this->type),
            'subject' => $this->data['subject'] ?? null,
            'lines' => array_values(array_filter(
                array_merge($this->data['introLines'] ?? [], $this->data['outroLines'] ?? []),
            )),
            'action_text' => $this->data['actionText'] ?? null,
            'action_url' => $this->data['actionUrl'] ?? null,
            'level' => $this->data['level'] ?? 'info',
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
