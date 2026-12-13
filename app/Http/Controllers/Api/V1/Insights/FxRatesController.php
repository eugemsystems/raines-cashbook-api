<?php

namespace App\Http\Controllers\Api\V1\Insights;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Fx\DbFxRateSource;
use App\Support\Money\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The reference rate the platform would apply for a pair on a date (entries can still carry their own manual rate). */
class FxRatesController extends Controller
{
    public function show(Request $request, Business $business, DbFxRateSource $source): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'alpha', 'size:3'], 'to' => ['required', 'alpha', 'size:3'], 'date' => ['sometimes', 'date_format:Y-m-d']]);
        $from = strtoupper($data['from']);
        $to = strtoupper($data['to']);
        abort_unless(Currency::isSupported($from) && Currency::isSupported($to), 422, 'Unsupported currency.');
        $date = CarbonImmutable::parse($data['date'] ?? today($business->timezone)->toDateString());

        if ($from === $to) {
            return response()->json(['data' => ['from' => $from, 'to' => $to, 'rate' => '1', 'source' => 'same_currency', 'rate_date' => $date->toDateString(), 'via' => null]]);
        }

        $hit = $source->lookup($from, $to, $date);

        if ($hit === null) {
            return response()->json(['message' => "No exchange rate is available for {$from} to {$to}. Enter the rate on the entry, or ask the platform admin to publish one.", 'code' => 'fx_rate_unavailable'], 404);
        }

        return response()->json(['data' => ['from' => $from, 'to' => $to, 'date' => $date->toDateString()] + $hit]);
    }
}
