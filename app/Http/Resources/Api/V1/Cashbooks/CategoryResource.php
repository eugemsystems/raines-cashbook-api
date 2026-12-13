<?php

namespace App\Http\Resources\Api\V1\Cashbooks;

use App\Models\Category;
use App\Models\TaxCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Category */
class CategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'kind' => $this->kind,
            'code' => $this->code,
            'parent_id' => $this->parent_id !== null ? Category::query()->withoutGlobalScopes()->whereKey($this->parent_id)->value('ulid') : null,
            'class' => $this->class,
            'default_tax_code_id' => $this->default_tax_code_id !== null ? TaxCode::query()->withoutGlobalScopes()->whereKey($this->default_tax_code_id)->value('ulid') : null,
            'export_code' => $this->export_code,
            'is_seeded' => $this->is_seeded,
            'sort' => $this->sort,
            'archived_at' => $this->archived_at,
        ];
    }
}
