<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\EntryRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EntryRevision */
class EntryRevisionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['version' => $this->version, 'action' => $this->action, 'changes' => $this->changes, 'actor_id' => $this->actor_id, 'created_at' => $this->created_at];
    }
}
