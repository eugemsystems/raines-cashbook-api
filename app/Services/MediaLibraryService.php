<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Single source of truth for the Media Library module's settings and the
 * actual upload — the store()/delete() side; StoreAttachmentRequest reads
 * the same settings to build its validation rules.
 */
class MediaLibraryService
{
    public function disk(): string
    {
        return Setting::get('media.disk', 'public') ?? 'public';
    }

    public function maxFileSizeKb(): int
    {
        return (int) (Setting::get('media.max_file_size_kb') ?: 10240);
    }

    /**
     * Comma-separated MIME types/wildcards (e.g. "image/*,application/pdf")
     * an admin allowed — empty means "no restriction beyond Laravel's own
     * `file` validation".
     *
     * @return list<string>
     */
    public function allowedMimeTypes(): array
    {
        return array_values(array_filter(array_map(
            trim(...),
            explode(',', Setting::get('media.allowed_mime_types') ?? ''),
        )));
    }

    public function store(UploadedFile $file, ?string $attachableType, ?int $attachableId, ?User $uploader): Attachment
    {
        $path = $file->store('attachments', $this->disk());

        throw_if($path === false, RuntimeException::class, 'Could not store the uploaded file.');

        return Attachment::create([
            'attachable_type' => $attachableType,
            'attachable_id' => $attachableId,
            'disk' => $this->disk(),
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $uploader?->getKey(),
        ]);
    }
}
