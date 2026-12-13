<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Spatie\Backup\BackupDestination\BackupDestination;
use Spatie\Backup\Tasks\Monitor\BackupDestinationStatus;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;

class ListBackupsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        $disk = Setting::get('backups.disk', 'local');
        $destination = BackupDestination::create($disk, config('backup.backup.name'));

        $maxAgeInDays = (int) (config('backup.monitor_backups.0.health_checks.'.MaximumAgeInDays::class) ?? 2);
        $status = new BackupDestinationStatus($destination, [new MaximumAgeInDays($maxAgeInDays)]);

        $isHealthy = $destination->connectionError === null && $status->isHealthy();

        $backups = $destination->connectionError === null
            ? $destination->backups()->map(fn ($backup) => [
                'path' => $backup->path(),
                'date' => $backup->date()->toIso8601String(),
                'size_in_bytes' => $backup->sizeInBytes(),
            ])->values()->all()
            : [];

        return response()->json([
            'data' => [
                'disk' => $disk,
                'healthy' => $isHealthy,
                'connection_error' => $destination->connectionError?->getMessage(),
                'backups' => $backups,
            ],
        ]);
    }
}
