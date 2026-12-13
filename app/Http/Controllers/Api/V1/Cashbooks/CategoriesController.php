<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Api\V1\Cashbooks\CategoryResource;
use App\Models\Business;
use App\Models\Category;
use App\Models\Entry;
use App\Models\TaxCode;
use App\Services\Cashbooks\BusinessDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Entry categories (a light chart of accounts: optional code, parent, class and default tax code). */
class CategoriesController extends CashbookController
{
    private const MAX_DEPTH = 3;

    public function index(Request $request, Business $business): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::query()->forBusiness($business)
                ->when(! $request->boolean('include_archived'), fn ($q) => $q->whereNull('archived_at'))
                ->orderBy('sort')->orderBy('name')->get()
        );
    }

    /** Adds the suggested categories for the business's type (a shop, a farm...) that it does not have yet. */
    public function addSuggested(Business $business): JsonResponse
    {
        return response()->json(['data' => ['added' => app(BusinessDefaults::class)->addSuggestedCategories($business)]]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $this->resolved($business, $request->validate($this->rules()));
        $this->assertNameFree($business, $data['name']);

        $category = Category::create(['business_id' => $business->id] + $data);

        return (new CategoryResource($category->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $category): CategoryResource
    {
        $model = $this->find($business, $category);
        $data = $this->resolved($business, $request->validate($this->rules(partial: true)), $model);

        if (isset($data['name']) && mb_strtolower($data['name']) !== mb_strtolower($model->name)) {
            $this->assertNameFree($business, $data['name'], $model);
        }

        $model->update($data);

        return new CategoryResource($model);
    }

    public function archive(Business $business, string $category): CategoryResource
    {
        $model = $this->find($business, $category);
        $model->update(['archived_at' => now()]);

        return new CategoryResource($model);
    }

    public function unarchive(Business $business, string $category): CategoryResource
    {
        $model = $this->find($business, $category);
        $this->assertNameFree($business, $model->name, $model);
        $model->update(['archived_at' => null]);

        return new CategoryResource($model);
    }

    /**
     * Deleting a category that entries use needs `?reassign_to=<category>` (entries move over)
     * or you should archive it instead.
     */
    public function destroy(Request $request, Business $business, string $category): Response
    {
        $model = $this->find($business, $category);
        $used = Entry::withTrashed()->forBusiness($business)->where('category_id', $model->id)->exists();

        if (Category::query()->forBusiness($business)->where('parent_id', $model->id)->exists()) {
            throw new BusinessRuleException('category_has_children', 'Move or delete the sub-categories first.');
        }

        DB::transaction(function () use ($request, $business, $model, $used): void {
            if ($used) {
                $target = $request->filled('reassign_to')
                    ? Category::query()->forBusiness($business)->where('ulid', (string) $request->query('reassign_to'))->whereKeyNot($model->id)->first()
                    : null;

                if ($target === null) {
                    throw new BusinessRuleException('category_in_use', 'Entries use this category. Archive it, or delete it with reassign_to=<another category>.');
                }

                Entry::withTrashed()->forBusiness($business)->where('category_id', $model->id)->update(['category_id' => $target->id]);
            }

            $model->delete();
        });

        return response()->noContent();
    }

    private function find(Business $business, string $ulid): Category
    {
        return Category::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(bool $partial = false): array
    {
        return [
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:100'],
            'kind' => ['sometimes', Rule::in(['in', 'out', 'both'])],
            'code' => ['sometimes', 'nullable', 'string', 'max:30'],
            'parent_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'class' => ['sometimes', 'nullable', Rule::in(['income', 'expense', 'asset', 'liability', 'equity', 'transfer', 'other'])],
            'default_tax_code_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'export_code' => ['sometimes', 'nullable', 'string', 'max:30'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * Turns parent / tax-code ulids into ids of THIS business and enforces the depth limit and code uniqueness.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolved(Business $business, array $data, ?Category $self = null): array
    {
        if (array_key_exists('parent_id', $data)) {
            if ($data['parent_id'] === null) {
                $data['parent_id'] = null;
            } else {
                $parent = Category::query()->forBusiness($business)->where('ulid', $data['parent_id'])->first()
                    ?? throw ValidationException::withMessages(['parent_id' => 'Unknown parent category.']);

                $depth = 1;
                for ($node = $parent; $node->parent_id !== null && $depth < 10; $depth++) {
                    if ($self !== null && $node->id === $self->id) {
                        throw ValidationException::withMessages(['parent_id' => 'A category cannot sit under itself.']);
                    }
                    $node = Category::query()->forBusiness($business)->findOrFail($node->parent_id);
                }

                if ($self !== null && $parent->id === $self->id || $depth >= self::MAX_DEPTH) {
                    throw ValidationException::withMessages(['parent_id' => 'Categories can be nested at most '.self::MAX_DEPTH.' levels deep.']);
                }

                $data['parent_id'] = $parent->id;
            }
        }

        if (array_key_exists('default_tax_code_id', $data)) {
            $data['default_tax_code_id'] = $data['default_tax_code_id'] === null ? null
                : (TaxCode::query()->forBusiness($business)->where('ulid', $data['default_tax_code_id'])->value('id')
                    ?? throw ValidationException::withMessages(['default_tax_code_id' => 'Unknown tax code.']));
        }

        if (! empty($data['code'])) {
            $clash = Category::query()->forBusiness($business)->where('code', $data['code'])
                ->when($self !== null, fn ($q) => $q->whereKeyNot($self->id))->exists();

            if ($clash) {
                throw ValidationException::withMessages(['code' => 'That code is already used.']);
            }
        }

        return $data;
    }

    private function assertNameFree(Business $business, string $name, ?Category $except = null): void
    {
        $taken = Category::query()->forBusiness($business)->whereNull('archived_at')
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have a category with that name.']);
        }
    }
}
