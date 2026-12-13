<?php

namespace App\Models;

use App\ImpersonationMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $impersonator_id
 * @property string|null $impersonator_name
 * @property string|null $impersonator_email
 * @property int|null $target_id
 * @property string|null $target_name
 * @property string|null $target_email
 * @property ImpersonationMode $mode
 * @property string $reason
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 */
#[Fillable(['impersonator_id', 'impersonator_name', 'impersonator_email', 'target_id', 'target_name', 'target_email', 'mode', 'reason', 'started_at', 'ended_at'])]
class ImpersonationLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'mode' => ImpersonationMode::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
