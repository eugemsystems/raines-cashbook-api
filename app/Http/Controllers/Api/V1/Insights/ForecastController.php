<?php

namespace App\Http\Controllers\Api\V1\Insights;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\MoneyAccount;
use App\Services\Businesses\BusinessAccess;
use App\Services\Insights\ForecastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cash-flow forecast per money account. Needs `totals.view`. */
class ForecastController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly ForecastService $forecast) {}

    public function show(Request $request, Business $business): JsonResponse
    {
        $account = $this->account($request, $business);
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'min:7', 'max:366']])['days'] ?? 90);

        return response()->json(['data' => $this->forecast->forecast($business, $account, $days)]);
    }

    public function accuracy(Request $request, Business $business): JsonResponse
    {
        $account = $this->account($request, $business);

        return response()->json(['data' => $this->forecast->accuracy($business, $account)]);
    }

    private function account(Request $request, Business $business): MoneyAccount
    {
        abort_unless($this->access->can($request->user(), $business, 'totals.view'), 403, 'You do not have permission to do that.');
        $ulid = $request->validate(['account' => ['sometimes', 'nullable', 'string', 'max:40']])['account'] ?? null;
        $q = MoneyAccount::query()->forBusiness($business);

        return $ulid === null ? $q->orderByDesc('is_default')->orderBy('id')->firstOrFail() : $q->where('ulid', (string) $ulid)->firstOrFail();
    }
}
