<?php

namespace App\Services\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Attachment;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** The bills and receipts attached to entries. */
class EntryFileService
{
    /** @return list<array{id: string, name: string, size: int, type: string}> */
    public function present(Entry $entry): array
    {
        return array_values($entry->files()->orderBy('id')->get()->map(fn (Attachment $a): array => [
            'id' => (string) $a->ulid, 'name' => $a->original_name, 'size' => (int) $a->size, 'type' => $a->mime_type,
        ])->all());
    }

    /**
     * Stores all the files or none of them.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function add(Business $business, User $actor, Entry $entry, array $files): void
    {
        $disk = (string) config('entry_files.disk');
        $stored = [];

        try {
            DB::transaction(function () use ($business, $actor, $entry, $files, $disk, &$stored): void {
                // Two uploads at once must not both squeeze past the count.
                Entry::query()->forBusiness($business)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
                $max = (int) config('entry_files.max_per_entry');

                if ($entry->files()->count() + count($files) > $max) {
                    throw new BusinessRuleException('too_many_files', "An entry can have at most {$max} files.");
                }

                foreach ($files as $file) {
                    $path = $file->store("entries/{$business->ulid}/{$entry->ulid}", $disk);
                    throw_if($path === false, RuntimeException::class, 'Could not store the uploaded file.');
                    $stored[] = $path;

                    $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', '_', $file->getClientOriginalName()));

                    $entry->files()->create([
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => mb_substr($name === '' ? 'file' : $name, -150),
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => (int) $file->getSize(),
                        'uploaded_by' => $actor->id,
                    ]);
                }
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($stored);

            throw $e;
        }
    }

    public function download(Entry $entry, string $file): StreamedResponse
    {
        $attachment = $this->find($entry, $file);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404, 'This file is no longer available.');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function remove(Entry $entry, string $file): void
    {
        $this->find($entry, $file)->deleteWithFile();
    }

    private function find(Entry $entry, string $file): Attachment
    {
        return $entry->files()->where('ulid', $file)->firstOrFail();
    }
}
