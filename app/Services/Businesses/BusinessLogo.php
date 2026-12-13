<?php

namespace App\Services\Businesses;

use App\Models\Business;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The logo printed on a business's quotes, invoices and receipts. Whatever is uploaded is redrawn as a small PNG,
 * so nothing but picture data is kept, and it is placed inside the page or PDF instead of being linked to.
 */
class BusinessLogo
{
    private const WIDTH = 480;

    private const HEIGHT = 240;

    public function store(Business $business, UploadedFile $file): void
    {
        $source = @imagecreatefromstring((string) $file->getContent());

        if ($source === false) {
            throw ValidationException::withMessages(['logo' => 'That picture could not be read. Use a PNG, JPG or WEBP file.']);
        }

        $scale = min(1, self::WIDTH / imagesx($source), self::HEIGHT / imagesy($source));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagepng($small, null, 9);
        $png = (string) ob_get_clean();

        $path = "logos/{$business->ulid}/".Str::random(16).'.png';
        Storage::disk('local')->put($path, $png);
        $this->replace($business, $path);
    }

    public function remove(Business $business): void
    {
        $this->replace($business, null);
    }

    public function dataUri(Business $business): ?string
    {
        $path = $business->getAttribute('logo_path');

        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }

    private function replace(Business $business, ?string $path): void
    {
        $old = $business->getAttribute('logo_path');
        $business->forceFill(['logo_path' => $path])->save();

        if (is_string($old) && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
    }
}
