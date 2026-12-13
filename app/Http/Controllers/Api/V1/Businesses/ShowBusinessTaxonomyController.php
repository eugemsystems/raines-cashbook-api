<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use App\Models\BusinessSubcategory;
use App\Models\BusinessType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ShowBusinessTaxonomyController extends Controller
{
    /** Categories (with sub-categories) and types for the Add-Business form. */
    public function __invoke(): JsonResponse
    {
        $categories = BusinessCategory::query()->where('is_active', true)->orderBy('sort')->orderBy('name')
            ->with(['subcategories' => fn ($q) => $q->where('is_active', true)->orderBy('sort')->orderBy('name')])
            ->get()
            ->map(fn (BusinessCategory $c): array => [
                'id' => $c->ulid,
                'name' => $c->name,
                'icon_key' => $c->icon_key,
                'subcategories' => $c->subcategories->map(fn (BusinessSubcategory $s): array => ['id' => $s->ulid, 'name' => $s->name])->all(),
            ]);

        $types = BusinessType::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->map(fn (BusinessType $t): array => ['id' => $t->ulid, 'name' => $t->name]);

        $currencies = Collection::make((array) config('platform.currencies'))
            ->map(fn (array $c, string $code): array => ['code' => $code, 'name' => $c['name'], 'symbol' => $c['symbol']])
            ->values()->all();

        return response()->json(['data' => ['categories' => $categories, 'types' => $types, 'currencies' => $currencies]]);
    }
}
