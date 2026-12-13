<?php

namespace App\Console\Commands;

use App\Models\ImportBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Deletes the staged files of imports that were abandoned, cancelled, undone or finished long ago (the entries themselves stay). */
class PurgeStaleImports extends Command
{
    protected $signature = 'imports:purge-stale {--days=7 : Age at which an import\'s files are removed}';

    protected $description = 'Delete the uploaded and staged files of old imports';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $files = 0;
        $batches = 0;

        ImportBatch::withoutGlobalScopes()->where('updated_at', '<', $cutoff)->whereNotIn('status', ['importing', 'validating'])->whereNotNull('file_path')->orderBy('id')->each(function (ImportBatch $b) use (&$files, &$batches): void {
            $base = "imports/{$b->business_id}/{$b->ulid}";

            foreach (['.csv', '.rows.jsonl', '.rows.jsonl.tmp', '.errors.csv'] as $suffix) {
                if (Storage::disk('local')->exists($base.$suffix)) {
                    Storage::disk('local')->delete($base.$suffix);
                    $files++;
                }
            }

            // Abandoned uploads leave nothing worth keeping; finished ones keep their row counts for the history.
            if (in_array($b->status, ['uploaded', 'mapped', 'cancelled'], true)) {
                $b->delete();
                $batches++;
            } else {
                $b->forceFill(['file_path' => '', 'errors_path' => null])->save();
            }
        });

        $this->info("Removed {$files} file(s) and {$batches} abandoned upload(s).");

        return self::SUCCESS;
    }
}
