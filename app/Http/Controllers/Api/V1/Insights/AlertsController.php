<?php

namespace App\Http\Controllers\Api\V1\Insights;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\InsightAlert;
use App\Services\Businesses\BusinessAccess;
use App\Services\Insights\AnomalyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Anomaly alerts. Needs `reports.view` (owner, admin, accountant) and the plan feature `anomaly_alerts`. */
class AlertsController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly AnomalyService $anomalies) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'dismissed', 'resolved', 'all'])], 'type' => ['sometimes', 'string', 'max:30']]);
        $q = InsightAlert::query()->forBusiness($business)->orderByDesc('id');
        ($data['status'] ?? 'open') === 'all' || $q->where('status', $data['status'] ?? 'open');
        isset($data['type']) && $q->where('type', $data['type']);
        $rows = $q->paginate(50);

        return response()->json([
            'data' => $rows->getCollection()->map(fn (InsightAlert $a): array => $this->present($a))->values(),
            'meta' => ['total' => $rows->total(), 'open' => InsightAlert::query()->forBusiness($business)->where('status', 'open')->count()],
        ]);
    }

    public function update(Request $request, Business $business, string $alert): JsonResponse
    {
        $this->authorise($request, $business);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'dismissed', 'resolved'])]]);
        $a = InsightAlert::query()->forBusiness($business)->where('ulid', $alert)->firstOrFail();
        $a->forceFill([
            'status' => $data['status'],
            'dismissed_by' => $data['status'] === 'dismissed' ? $request->user()->id : null,
            'dismissed_at' => $data['status'] === 'dismissed' ? now() : null,
        ])->save();

        return response()->json(['data' => $this->present($a)]);
    }

    public function scan(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);

        return response()->json(['data' => ['new_alerts' => $this->anomalies->scan($business)]]);
    }

    private function authorise(Request $request, Business $business): void
    {
        abort_unless($this->access->can($request->user(), $business, 'reports.view'), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function present(InsightAlert $a): array
    {
        return ['id' => $a->ulid, 'type' => $a->type, 'severity' => $a->severity, 'title' => $a->title, 'entry_ids' => $a->entry_ids ?? [], 'evidence' => $a->evidence ?? [], 'status' => $a->status, 'created_at' => $a->created_at, 'dismissed_at' => $a->dismissed_at];
    }
}
