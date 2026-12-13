<?php

namespace App\Http\Controllers\Api\V1\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShowMonitoringStatusController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The recent-exceptions list reads Pulse's own `pulse_entries` table
     * directly (type=exception) — Sentry/Flare's own richer, alerting-capable
     * views live on their external dashboards, not something this app can
     * query locally.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'pulse_enabled' => (bool) config('pulse.enabled'),
                'error_tracking_enabled' => Setting::get('monitoring.error_tracking_enabled') === '1',
                'error_tracking_provider' => Setting::get('monitoring.error_tracking_provider', 'flare'),
                'sentry_configured' => filled(Setting::get('monitoring.sentry_dsn')),
                'flare_configured' => filled(Setting::get('monitoring.flare_key')),
                'recent_exceptions' => $this->recentExceptions(),
            ],
        ]);
    }

    /**
     * @return list<array{class: string, location: string|null, last_seen: string}>
     */
    private function recentExceptions(): array
    {
        if (! config('pulse.enabled') || ! Schema::hasTable('pulse_entries')) {
            return [];
        }

        return array_values(DB::table('pulse_entries')
            ->where('type', 'exception')
            ->orderByDesc('timestamp')
            ->limit(20)
            ->get()
            ->map(function (object $row): array {
                [$class, $location] = json_decode((string) $row->key, true) + [null, null];

                return [
                    'class' => $class ?? 'Unknown',
                    'location' => $location,
                    'last_seen' => date(DATE_ATOM, (int) $row->timestamp),
                ];
            })
            ->all());
    }
}
