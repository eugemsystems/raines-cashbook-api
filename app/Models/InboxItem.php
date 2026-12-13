<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that arrived by email, WhatsApp or upload and waits to become an entry.
 *
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property string $channel
 * @property string|null $sender
 * @property string|null $subject
 * @property string|null $body
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property string $status
 * @property array<string, mixed>|null $extracted
 * @property string $confidence
 * @property int|null $entry_id
 * @property string|null $note
 * @property string|null $external_id
 * @property CarbonInterface $created_at
 */
class InboxItem extends Model
{
    use BelongsToBusiness, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['extracted' => 'array'];
    }
}
