<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $business_id
 * @property int|null $book_id
 * @property int|null $created_by
 * @property string $type
 * @property string $format
 * @property array<string, mixed>|null $filters
 * @property array<string, mixed>|null $pdf_settings
 * @property string $status
 * @property int $row_count
 * @property string|null $file_path
 * @property int|null $file_size
 * @property string|null $error
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
class ReportRequest extends Model
{
    use BelongsToBusiness;
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'pdf_settings' => 'array', 'expires_at' => 'datetime'];
    }
}
