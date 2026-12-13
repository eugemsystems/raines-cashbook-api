<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Api\V1\Cashbooks\TaxCodeResource;
use App\Models\Business;
use App\Models\Entry;
use App\Models\TaxCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tax codes are data the business owns — no rate is ever hard-coded (docs §0.1 #14). */
class TaxCodesController extends CashbookController
{
    public function index(Business $business): AnonymousResourceCollection
    {
        return TaxCodeResource::collection(TaxCode::query()->forBusiness($business)->orderBy('code')->get());
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate($this->rules());
        $this->assertCodeFree($business, $data['code']);

        $tax = TaxCode::create(['business_id' => $business->id] + $data);

        return (new TaxCodeResource($tax->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $taxCode): TaxCodeResource
    {
        $model = $this->find($business, $taxCode);
        $data = $request->validate($this->rules(partial: true));

        if (isset($data['code']) && $data['code'] !== $model->code) {
            $this->assertCodeFree($business, $data['code']);
        }

        // Entries keep the tax they were saved with; changing a rate only affects entries saved afterwards.
        $model->update($data);

        return new TaxCodeResource($model);
    }

    public function destroy(Business $business, string $taxCode): Response
    {
        $model = $this->find($business, $taxCode);

        if (Entry::withTrashed()->forBusiness($business)->where('tax_code_id', $model->id)->exists()) {
            throw new BusinessRuleException('tax_code_in_use', 'Entries use this tax code. Deactivate it instead.');
        }

        $model->delete();

        return response()->noContent();
    }

    private function find(Business $business, string $ulid): TaxCode
    {
        return TaxCode::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:100'],
            'code' => [$required, 'string', 'max:20'],
            'rate_bps' => [$required, 'integer', 'between:0,10000'],
            'kind' => ['sometimes', Rule::in(['output', 'input', 'exempt', 'zero_rated'])],
            'inclusive_default' => ['sometimes', 'boolean'],
            // The ZIMRA tax id from the fiscal device's tax table; empty = matched by rate and type.
            'zimra_tax_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function assertCodeFree(Business $business, string $code): void
    {
        if (TaxCode::query()->forBusiness($business)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => 'That code is already used.']);
        }
    }
}
