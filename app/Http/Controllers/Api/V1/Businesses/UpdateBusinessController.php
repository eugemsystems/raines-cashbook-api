<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\BusinessRole;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\UpdateBusinessRequest;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessSubcategory;
use App\Models\BusinessType;
use App\Models\MoneyAccount;
use App\Services\AuditLogService;
use App\Services\Businesses\BusinessAccess;
use App\Services\Businesses\BusinessCurrencyService;
use App\Services\Businesses\ProfileStrength;
use Illuminate\Support\Facades\DB;

class UpdateBusinessController extends Controller
{
    public function __invoke(UpdateBusinessRequest $request, Business $business, ProfileStrength $strength, AuditLogService $audit, BusinessCurrencyService $currencies, BusinessAccess $access): BusinessResource
    {
        $data = $request->safe()->except(['business_category_id', 'business_subcategory_id', 'business_type_id', 'currency', 'extra_currencies', 'currency_confirm_name']);
        $currency = $request->validated('currency');
        $confirm = $request->validated('currency_confirm_name');
        $extra = $request->has('extra_currencies') ? array_values(array_unique(array_map('strtoupper', (array) $request->validated('extra_currencies')))) : null;

        $lookups = [
            'business_category_id' => BusinessCategory::class,
            'business_subcategory_id' => BusinessSubcategory::class,
            'business_type_id' => BusinessType::class,
        ];

        foreach ($lookups as $key => $model) {
            if ($request->has($key)) {
                $ulid = $request->input($key);
                $data[$key] = is_string($ulid) && $ulid !== '' ? $model::query()->where('ulid', $ulid)->value('id') : null;
            }
        }

        $oldCurrency = $business->currency;
        $relabel = is_string($currency) && $currency !== $oldCurrency && filled($confirm);

        // Only the Primary Admin may relabel a main currency that already has amounts.
        abort_if($relabel && ! $access->roleFor($request->user(), $business)?->is(BusinessRole::PRIMARY_ADMIN), 403, 'Only the business owner can relabel the main currency.');

        DB::transaction(function () use ($business, $data, $currency, $currencies, $extra, $relabel, $confirm): void {
            $business->fill($data)->save();

            if (is_string($currency)) {
                $relabel ? $currencies->relabel($business, $currency, (string) $confirm) : $currencies->change($business, $currency);
            }

            if ($extra !== null) {
                $this->setExtraCurrencies($business, $extra);
            }
        });
        $strength->refresh($business);
        $audit->record('business.updated', $request->user(), $business, ['fields' => [...array_keys($data), ...(is_string($currency) ? ['currency'] : []), ...($extra !== null ? ['extra_currencies'] : [])]], $request->ip());

        if ($relabel && $business->currency !== $oldCurrency) {
            $audit->record('business.currency_relabelled', $request->user(), $business, ['from' => $oldCurrency, 'to' => $business->currency], $request->ip());
        }

        return new BusinessResource($business->load('category', 'type'));
    }

    /**
     * Ticks and unticks the other currencies. One still used by a cashbook or a money account with money in it stays.
     *
     * @param  list<string>  $codes
     */
    private function setExtraCurrencies(Business $business, array $codes): void
    {
        $codes = array_values(array_diff($codes, [$business->currency]));

        foreach (array_diff((array) ($business->extra_currencies ?? []), $codes) as $removed) {
            $used = Book::query()->forBusiness($business)->where('currency', $removed)->exists()
                || MoneyAccount::query()->forBusiness($business)->where('currency', $removed)->where(fn ($q) => $q->where('cached_balance_minor', '!=', 0)->orWhere('opening_balance_minor', '!=', 0))->exists();

            if ($used) {
                throw new BusinessRuleException('currency_in_use', "{$removed} is still used by a cashbook or money account, so it stays on the list. Archive those first.");
            }
        }

        $business->forceFill(['extra_currencies' => $codes])->save();
    }
}
