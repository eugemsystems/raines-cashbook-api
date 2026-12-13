<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property string $role
 * @property list<array<string, mixed>> $content
 * @property list<array<string, mixed>>|null $tool_calls
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string|null $model
 * @property int|null $latency_ms
 * @property Carbon $created_at
 */
class CoachMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array', 'tool_calls' => 'array'];
    }
}
