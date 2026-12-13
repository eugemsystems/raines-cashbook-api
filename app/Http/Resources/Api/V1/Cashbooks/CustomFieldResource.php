<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\Book;
use App\Models\CustomField;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CustomField */
class CustomFieldResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'book_id' => $this->book_id !== null ? Book::query()->withoutGlobalScopes()->whereKey($this->book_id)->value('ulid') : null,
            'label' => $this->label,
            'type' => $this->type,
            'options' => $this->options,
            'required' => $this->required,
            'sort' => $this->sort,
            'archived_at' => $this->archived_at,
        ];
    }
}
