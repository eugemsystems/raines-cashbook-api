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
 * @property string $kind
 * @property string $status
 * @property string $original_name
 * @property string $file_path
 * @property string|null $errors_path
 * @property list<string>|null $headers
 * @property list<list<string>>|null $sample
 * @property array<string, mixed>|null $mapping
 * @property array<string, mixed>|null $options
 * @property array<string, list<int>>|null $created
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $error_rows
 * @property int $duplicate_rows
 * @property int $imported_rows
 * @property int $skipped_rows
 * @property int $committed_through
 * @property string|null $error
 * @property Carbon|null $committed_at
 * @property Carbon|null $undone_at
 */
class ImportBatch extends Model
{
    use BelongsToBusiness;
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['headers' => 'array', 'sample' => 'array', 'mapping' => 'array', 'options' => 'array', 'created' => 'array', 'committed_at' => 'datetime', 'undone_at' => 'datetime'];
    }
}
