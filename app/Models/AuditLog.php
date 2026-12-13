<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The system-wide audit trail (build plan Section 8) — one row per
 * security/administrative event. Entries are immutable by design: no
 * update or delete route exists anywhere in the app, and the model itself
 * refuses both, so an accidental `$log->update(...)` fails loudly instead
 * of silently corrupting the trail.
 *
 * @property int $id
 * @property string $event
 * @property int|null $causer_id
 * @property string|null $causer_name
 * @property string|null $causer_email
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['event', 'causer_id', 'causer_name', 'causer_email', 'subject_type', 'subject_id', 'subject_label', 'properties', 'ip_address'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log): void {
            $log->created_at ??= now();
        });

        static::updating(function (): never {
            throw new LogicException('Audit log entries are immutable and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit log entries are immutable and cannot be deleted.');
        });
    }
}
