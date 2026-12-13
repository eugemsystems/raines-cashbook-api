<?php

namespace App\Http\Controllers\Api\V1\Insights;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessFxOverride;
use App\Services\AuditLogService;
use App\Services\Businesses\BusinessAccess;
use App\Services\Insights\FxExposureService;
use App\Support\Money\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The business's own exchange rates, the unrealised FX gain/loss report and the consolidated multi-currency forecast.
 * Reading needs `totals.view`; changing the business's own rates needs `books.manage`.
 */
class FxInsightsController extends Controller
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly FxExposureService $exposure,
        private readonly AuditLogService $audit,
    ) {}

    public function overrides(Request $request, Business $business): JsonResponse
    {
        $this->read($request, $business);

        return response()->json(['data' => BusinessFxOverride::query()->forBusiness($business)->orderBy('base')->orderBy('quote')->get()->map(fn (BusinessFxOverride $o): array => $this->present($o))]);
    }

    public function setOverride(Request $request, Business $business): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'books.manage'), 403, 'You do not have permission to do that.');
        $data = $request->validate(['base' => ['required', 'string', 'size:3'], 'quote' => ['required', 'string', 'size:3'], 'rate' => ['required', 'regex:/^\d{1,10}(\.\d{1,10})?$/', 'gt:0']]);
        $base = strtoupper($data['base']);
        $quote = strtoupper($data['quote']);

        try {
            Currency::of($base);
            Currency::of($quote);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['base' => 'Unknown currency.']);
        }

        $base === $quote && throw ValidationException::withMessages(['quote' => 'Choose two different currencies.']);

        $row = BusinessFxOverride::query()->forBusiness($business)->where('base', $base)->where('quote', $quote)->first() ?? new BusinessFxOverride(['business_id' => $business->id, 'base' => $base, 'quote' => $quote]);
        $rate = (string) $data['rate'];
        is_numeric($rate) || throw ValidationException::withMessages(['rate' => 'Enter a number.']);
        $row->rate = bcadd($rate, '0', 10);
        $row->created_by = $request->user()->id;
        $row->save();
        $this->audit->record('fx.override.set', $request->user(), $business, ['pair' => "$base/$quote", 'rate' => $row->rate], $request->ip());

        return response()->json(['data' => $this->present($row)]);
    }

    public function deleteOverride(Request $request, Business $business, int $override): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'books.manage'), 403, 'You do not have permission to do that.');
        $row = BusinessFxOverride::query()->forBusiness($business)->whereKey($override)->firstOrFail();
        $row->delete();
        $this->audit->record('fx.override.removed', $request->user(), $business, ['pair' => "{$row->base}/{$row->quote}"], $request->ip());

        return response()->json(null, 204);
    }

    public function unrealised(Request $request, Business $business): JsonResponse
    {
        $this->read($request, $business);

        return response()->json(['data' => $this->exposure->unrealised($business)]);
    }

    public function consolidated(Request $request, Business $business): JsonResponse
    {
        $this->read($request, $business);
        $days = (int) ($request->validate(['days' => ['sometimes', 'integer', 'min:7', 'max:366']])['days'] ?? 90);

        return response()->json(['data' => $this->exposure->consolidated($business, $days)]);
    }

    private function read(Request $request, Business $business): void
    {
        abort_unless($this->access->can($request->user(), $business, 'totals.view'), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function present(BusinessFxOverride $o): array
    {
        return ['id' => $o->id, 'base' => $o->base, 'quote' => $o->quote, 'rate' => $o->rate];
    }
}
