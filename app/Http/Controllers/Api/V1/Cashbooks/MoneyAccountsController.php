<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Resources\Api\V1\Cashbooks\MoneyAccountResource;
use App\Models\Business;
use App\Models\MoneyAccount;
use App\Services\Businesses\BusinessAccess;
use App\Services\Cashbooks\MoneyAccountService;
use App\Support\Money\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Money accounts: the containers of money (cash box, bank, mobile wallet), each with its own currency. */
class MoneyAccountsController extends CashbookController
{
    public function __construct(private readonly MoneyAccountService $accounts) {}

    public function index(Request $request, Business $business): AnonymousResourceCollection
    {
        $show = app(BusinessAccess::class)->can($request->user(), $business, 'totals.view');
        $accounts = MoneyAccount::query()->forBusiness($business)->orderBy('sort')->orderBy('id')->get();

        return MoneyAccountResource::collection($accounts->map(function (MoneyAccount $a) use ($show): MoneyAccountResource {
            $resource = new MoneyAccountResource($a);
            $resource->showBalance = $show;

            return $resource;
        }));
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $account = $this->accounts->create($business, $request->validate($this->rules()));

        return (new MoneyAccountResource($account->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Business $business, string $account): MoneyAccountResource
    {
        $data = $request->validate($this->rules(partial: true));

        return new MoneyAccountResource($this->accounts->update($business, $this->find($business, $account), $data));
    }

    public function destroy(Business $business, string $account): Response
    {
        $this->accounts->delete($this->find($business, $account));

        return response()->noContent();
    }

    public function archive(Business $business, string $account): MoneyAccountResource
    {
        return new MoneyAccountResource($this->accounts->archive($this->find($business, $account), true));
    }

    public function unarchive(Business $business, string $account): MoneyAccountResource
    {
        return new MoneyAccountResource($this->accounts->archive($this->find($business, $account), false));
    }

    public function makeDefault(Business $business, string $account): MoneyAccountResource
    {
        return new MoneyAccountResource($this->accounts->makeDefault($business, $this->find($business, $account)));
    }

    public function balance(Request $request, Business $business, string $account): JsonResponse
    {
        abort_unless(app(BusinessAccess::class)->can($request->user(), $business, 'totals.view'), 403, 'You do not have permission to do that.');

        return response()->json(['data' => $this->accounts->balance($this->find($business, $account))]);
    }

    private function find(Business $business, string $ulid): MoneyAccount
    {
        return MoneyAccount::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:100'],
            'kind' => ['sometimes', Rule::in(['cash', 'bank', 'mobile_money', 'petty_cash', 'card', 'other'])],
            'currency' => ['sometimes', Rule::in(Currency::supportedCodes())],
            'opening_balance_minor' => ['sometimes', 'integer', 'between:-9000000000000,9000000000000'],
            'opening_balance_date' => ['sometimes', 'nullable', 'date'],
            'institution' => ['sometimes', 'nullable', 'string', 'max:100'],
            'account_number_masked' => ['sometimes', 'nullable', 'string', 'max:40'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
