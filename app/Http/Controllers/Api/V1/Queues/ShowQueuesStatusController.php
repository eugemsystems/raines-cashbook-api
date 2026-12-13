<?php

namespace App\Http\Controllers\Api\V1\Queues;

use App\Http\Controllers\Controller;
use App\Services\ModuleManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShowQueuesStatusController extends Controller
{
    /**
     * Every job's Pulse-recorded event type — see
     * vendor/laravel/pulse/src/Recorders/Queues.php.
     *
     * @var list<string>
     */
    private const TYPES = ['queued', 'processing', 'processed', 'released', 'failed'];

    /**
     * The 24-hour rollup tier's bucket width, in seconds — see
     * Laravel\Pulse\Storage\DatabaseStorage::periods().
     */
    private const PERIOD = 1440;

    /**
     * Handle the incoming request.
     */
    public function __invoke(ModuleManager $modules): JsonResponse
    {
        $pulseEnabled = $modules->isEnabled('monitoring') && config('pulse.enabled');

        return response()->json([
            'data' => [
                'pulse_enabled' => (bool) $pulseEnabled,
                'throughput' => $pulseEnabled ? $this->throughput() : [],
                'failed_jobs' => $this->recentFailedJobs(),
            ],
        ]);
    }

    /**
     * @return list<array{key: string, type: string, count: int}>
     */
    private function throughput(): array
    {
        if (! Schema::hasTable('pulse_aggregates')) {
            return [];
        }

        return array_values(DB::table('pulse_aggregates')
            ->select('key', 'type')
            ->selectRaw('SUM(value) as count')
            ->whereIn('type', self::TYPES)
            ->where('aggregate', 'count')
            ->where('period', self::PERIOD)
            ->where('bucket', '>=', now()->subDay()->getTimestamp())
            ->groupBy('key', 'type')
            ->orderBy('key')
            ->get()
            ->map(fn (object $row): array => [
                'key' => (string) $row->key,
                'type' => $row->type,
                'count' => (int) $row->count,
            ])
            ->all());
    }

    /**
     * @return list<array{connection: string, queue: string, exception: string, failed_at: string}>
     */
    private function recentFailedJobs(): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return [];
        }

        return array_values(DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit(20)
            ->get()
            ->map(fn (object $row): array => [
                'connection' => $row->connection,
                'queue' => $row->queue,
                'exception' => str((string) $row->exception)->limit(200)->toString(),
                'failed_at' => $row->failed_at,
            ])
            ->all());
    }
}
