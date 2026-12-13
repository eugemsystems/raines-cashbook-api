<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Resources\Api\V1\Cashbooks\CustomFieldResource;
use App\Models\Book;
use App\Models\Business;
use App\Models\CustomField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Extra fields a business wants on its entries. Values live on the entry, keyed by the field's id. */
class CustomFieldsController extends CashbookController
{
    private const MAX_FIELDS = 20;

    public function index(Business $business): AnonymousResourceCollection
    {
        return CustomFieldResource::collection(CustomField::query()->forBusiness($business)->whereNull('archived_at')->orderBy('sort')->orderBy('id')->get());
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['text', 'number', 'date', 'select', 'checkbox'])],
            'options' => ['required_if:type,select', 'nullable', 'array', 'min:1', 'max:50'],
            'options.*' => ['string', 'max:80', 'distinct'],
            'required' => ['sometimes', 'boolean'],
            'book_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ]);

        $active = CustomField::query()->forBusiness($business)->whereNull('archived_at')->count();

        if ($active >= self::MAX_FIELDS) {
            throw ValidationException::withMessages(['label' => 'You can have at most '.self::MAX_FIELDS.' custom fields.']);
        }

        $bookId = null;

        if (! empty($data['book_id'])) {
            $bookId = Book::query()->forBusiness($business)->where('ulid', $data['book_id'])->value('id')
                ?? throw ValidationException::withMessages(['book_id' => 'Unknown book.']);
        }

        $field = CustomField::create([
            'business_id' => $business->id,
            'book_id' => $bookId,
            'label' => trim($data['label']),
            'type' => $data['type'],
            'options' => $data['type'] === 'select' ? array_values($data['options']) : null,
            'required' => (bool) ($data['required'] ?? false),
            'sort' => $data['sort'] ?? 0,
        ]);

        return (new CustomFieldResource($field->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $field): CustomFieldResource
    {
        $model = CustomField::query()->forBusiness($business)->where('ulid', $field)->firstOrFail();
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:80'],
            'options' => ['sometimes', 'array', 'min:1', 'max:50'],
            'options.*' => ['string', 'max:80', 'distinct'],
            'required' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ]);

        // The type and the book are fixed: stored values would no longer match.
        if (isset($data['options']) && $model->type !== 'select') {
            unset($data['options']);
        }

        $model->update($data);

        return new CustomFieldResource($model);
    }

    /** Archiving hides the field from new entries; values already stored on entries are kept. */
    public function destroy(Business $business, string $field): CustomFieldResource
    {
        $model = CustomField::query()->forBusiness($business)->where('ulid', $field)->firstOrFail();
        $model->update(['archived_at' => now()]);

        return new CustomFieldResource($model);
    }
}
