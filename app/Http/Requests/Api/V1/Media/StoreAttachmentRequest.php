<?php

namespace App\Http\Requests\Api\V1\Media;

use App\Services\MediaLibraryService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreAttachmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Gated by the `can:media.attachments.upload` route middleware instead.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Max size and allowed MIME types are admin-configurable (Settings →
     * Media Library), so — like UpdateSettingsRequest — these rules are
     * built dynamically rather than hardcoded.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $media = app(MediaLibraryService::class);
        $allowedMimeTypes = $media->allowedMimeTypes();

        return [
            'file' => [
                'required',
                'file',
                'max:'.$media->maxFileSizeKb(),
                // Not the built-in `mimetypes:` rule — it matches exact MIME
                // types only, and the admin-configured list supports
                // wildcards (e.g. "image/*"), which only Str::is() glob-matches.
                function (string $attribute, mixed $value, callable $fail) use ($allowedMimeTypes): void {
                    if ($allowedMimeTypes === [] || ! $value instanceof UploadedFile) {
                        return;
                    }

                    if (! Str::is($allowedMimeTypes, (string) $value->getMimeType())) {
                        $fail('The :attribute must be one of the following types: '.implode(', ', $allowedMimeTypes).'.');
                    }
                },
            ],
            'attachable_type' => ['nullable', 'string', Rule::in(array_keys(config('media.attachable_models')))],
            'attachable_id' => ['nullable', 'integer', 'required_with:attachable_type'],
        ];
    }
}
