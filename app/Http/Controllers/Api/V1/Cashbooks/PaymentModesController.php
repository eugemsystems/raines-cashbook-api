<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Api\V1\Cashbooks\PaymentModeResource;
use App\Models\Business;
use App\Models\Entry;
use App\Models\PaymentMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentModesController extends CashbookController
{
    public function index(Request $request, Business $business): AnonymousResourceCollection
    {
        return PaymentModeResource::collection(
            PaymentMode::query()->forBusiness($business)
                ->when(! $request->boolean('include_archived'), fn ($q) => $q->whereNull('archived_at'))
                ->orderBy('sort')->orderBy('name')->get()
        );
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $this->assertNameFree($business, $data['name']);

        $mode = PaymentMode::create(['business_id' => $business->id, 'name' => trim($data['name']), 'sort' => PaymentMode::query()->forBusiness($business)->max('sort') + 1]);

        return (new PaymentModeResource($mode->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $mode): PaymentModeResource
    {
        $model = $this->find($business, $mode);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:60'], 'sort' => ['sometimes', 'integer', 'min:0']]);

        if (isset($data['name']) && mb_strtolower(trim($data['name'])) !== mb_strtolower($model->name)) {
            $this->assertNameFree($business, $data['name'], $model);
        }

        $model->update($data);

        return new PaymentModeResource($model);
    }

    public function archive(Business $business, string $mode): PaymentModeResource
    {
        $model = $this->find($business, $mode);
        $model->update(['archived_at' => now()]);

        return new PaymentModeResource($model);
    }

    public function unarchive(Business $business, string $mode): PaymentModeResource
    {
        $model = $this->find($business, $mode);
        $this->assertNameFree($business, $model->name, $model);
        $model->update(['archived_at' => null]);

        return new PaymentModeResource($model);
    }

    /** Reorders: body `{ "order": ["<mode id>", ...] }`. */
    public function reorder(Request $request, Business $business): AnonymousResourceCollection
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:200'], 'order.*' => ['string', 'max:40']]);

        DB::transaction(function () use ($business, $data): void {
            foreach (array_values($data['order']) as $position => $ulid) {
                PaymentMode::query()->forBusiness($business)->where('ulid', $ulid)->update(['sort' => $position]);
            }
        });

        return $this->index($request, $business);
    }

    public function destroy(Request $request, Business $business, string $mode): Response
    {
        $model = $this->find($business, $mode);
        $used = Entry::withTrashed()->forBusiness($business)->where('payment_mode_id', $model->id)->exists();

        DB::transaction(function () use ($request, $business, $model, $used): void {
            if ($used) {
                $target = $request->filled('reassign_to')
                    ? PaymentMode::query()->forBusiness($business)->where('ulid', (string) $request->query('reassign_to'))->whereKeyNot($model->id)->first()
                    : null;

                if ($target === null) {
                    throw new BusinessRuleException('payment_mode_in_use', 'Entries use this payment mode. Archive it, or delete it with reassign_to=<another payment mode>.');
                }

                Entry::withTrashed()->forBusiness($business)->where('payment_mode_id', $model->id)->update(['payment_mode_id' => $target->id]);
            }

            $model->delete();
        });

        return response()->noContent();
    }

    private function find(Business $business, string $ulid): PaymentMode
    {
        return PaymentMode::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function assertNameFree(Business $business, string $name, ?PaymentMode $except = null): void
    {
        $taken = PaymentMode::query()->forBusiness($business)->whereNull('archived_at')
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have a payment mode with that name.']);
        }
    }
}
