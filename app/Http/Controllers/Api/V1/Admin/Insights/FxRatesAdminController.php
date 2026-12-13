<?php

namespace App\Http\Controllers\Api\V1\Admin\Insights;

use App\Http\Controllers\Controller;
use App\Models\FxRate;
use App\Services\AuditLogService;
use App\Support\Money\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Platform reference rates: see what is stored and publish or remove admin overrides (which beat the provider feed). */
class FxRatesAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = FxRate::query()->orderByDesc('rate_date')->orderBy('base')->orderBy('quote');
        $request->filled('quote') && $q->where('quote', strtoupper((string) $request->query('quote')));
        $request->filled('source') && $q->where('source', (string) $request->query('source'));

        return response()->json(['data' => $q->limit(200)->get()->map(fn (FxRate $r): array => $this->present($r))]);
    }

    public function upsert(Request $request, AuditLogService $audit): JsonResponse
    {
        $data = $request->validate(['base' => ['required', 'alpha', 'size:3'], 'quote' => ['required', 'alpha', 'size:3', 'different:base'], 'rate' => ['required', 'numeric', 'gt:0', 'lt:1000000000'], 'date' => ['sometimes', 'date_format:Y-m-d']]);
        $base = strtoupper($data['base']);
        $quote = strtoupper($data['quote']);
        abort_unless(Currency::isSupported($base) && Currency::isSupported($quote), 422, 'Unsupported currency.');

        $date = $data['date'] ?? today()->toDateString();
        $rate = FxRate::query()->whereDate('rate_date', $date)->where('base', $base)->where('quote', $quote)->where('source', 'admin')->first()
            ?? new FxRate(['rate_date' => $date, 'base' => $base, 'quote' => $quote, 'source' => 'admin']);
        $rate->forceFill(['rate' => number_format((float) $data['rate'], 10, '.', ''), 'created_by' => $request->user()->id])->save();
        $audit->record('admin.fx.override', $request->user(), null, ['base' => $base, 'quote' => $quote, 'rate' => (string) $rate->rate, 'date' => $rate->rate_date->toDateString()], $request->ip());

        return response()->json(['data' => $this->present($rate)], 201);
    }

    public function destroy(Request $request, FxRate $rate, AuditLogService $audit): JsonResponse
    {
        abort_unless($rate->source === 'admin', 422, 'Only admin overrides can be removed.');
        $rate->delete();
        $audit->record('admin.fx.override_removed', $request->user(), null, ['base' => $rate->base, 'quote' => $rate->quote, 'date' => $rate->rate_date->toDateString()], $request->ip());

        return response()->json(['message' => 'Override removed.']);
    }

    /** @return array<string, mixed> */
    private function present(FxRate $r): array
    {
        return ['id' => $r->id, 'date' => $r->rate_date->toDateString(), 'base' => $r->base, 'quote' => $r->quote, 'rate' => (string) $r->rate, 'source' => $r->source];
    }
}
