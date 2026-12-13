<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One API key for an AI provider, entered under Admin > AI. The key itself is encrypted and never sent back to a screen.
 *
 * @property int $id
 * @property string $ulid
 * @property string $provider gemini | anthropic | groq
 * @property string $label
 * @property string $secret
 * @property bool $is_active
 * @property Carbon|null $rest_until
 * @property string|null $last_error
 * @property Carbon|null $last_used_at
 * @property Carbon|null $uses_on
 * @property int $uses_today
 * @property int|null $created_by
 */
class AiKey extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected $attributes = ['is_active' => true, 'uses_today' => 0];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'rest_until' => 'datetime',
            'last_used_at' => 'datetime',
            'uses_on' => 'date',
            'uses_today' => 'integer',
        ];
    }

    public function usesToday(): int
    {
        return $this->uses_on?->isToday() ? $this->uses_today : 0;
    }
}
