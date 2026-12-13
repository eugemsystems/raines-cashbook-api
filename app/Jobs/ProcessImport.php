<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Imports\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Validates or commits one import batch in the background. A crash marks the batch failed (commit stays resumable). */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(private readonly int $batchId, private readonly string $step, private readonly ?int $userId = null, private readonly ?string $ip = null) {}

    public function handle(ImportService $imports): void
    {
        $lock = Cache::lock("import:{$this->batchId}", 3600);

        if (! $lock->get()) {
            return;
        }

        $batch = ImportBatch::query()->find($this->batchId);

        if ($batch === null) {
            $lock->release();

            return;
        }

        try {
            if ($this->step === 'validate') {
                $imports->validate($batch);
            } else {
                $imports->commit($batch, User::query()->findOrFail($this->userId ?? $batch->created_by), $this->ip);
            }
        } catch (\Throwable $e) {
            report($e);
            $batch->refresh();

            // A stale job that lost a race with undo/cancel must not bring the batch back to life.
            $batch->status === ($this->step === 'validate' ? 'validating' : 'importing') && $batch->update(['status' => $this->step === 'validate' ? 'failed' : 'importing', 'error' => $this->step === 'validate' ? 'The file could not be checked.' : 'The import stopped part-way. Run it again to continue.']);
        } finally {
            $lock->release();
        }
    }
}
