<?php

namespace App\Http\Controllers\Api\V1\Admin\Coach;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\CoachUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Coach metering for staff: messages and tokens per business for a month, biggest first. */
class CoachUsageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['sometimes', 'regex:/^\d{4}-\d{2}$/']]);
        $month = $data['month'] ?? now()->format('Y-m');
        $rows = CoachUsage::query()->where('month', $month)->orderByDesc('tokens')->limit(200)->get();
        $names = Business::query()->whereIn('id', $rows->pluck('business_id'))->pluck('name', 'id');

        return response()->json([
            'data' => $rows->map(fn (CoachUsage $u): array => ['business' => $names[$u->business_id] ?? '(deleted)', 'messages' => $u->messages, 'tokens' => $u->tokens])->all(),
            'meta' => ['month' => $month, 'messages' => (int) $rows->sum('messages'), 'tokens' => (int) $rows->sum('tokens')],
        ]);
    }
}
