<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Single source of truth for writing and reading the audit trail (build
 * plan Section 8) — every security/administrative event across the app
 * should record through record(), not write to the audit_logs table
 * directly, so the shape stays consistent everywhere it's read.
 */
class AuditLogService
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        string $event,
        ?User $causer = null,
        ?Model $subject = null,
        array $properties = [],
        ?string $ipAddress = null,
    ): AuditLog {
        return AuditLog::create([
            'event' => $event,
            'causer_id' => $causer?->id,
            'causer_name' => $causer?->name,
            'causer_email' => $causer?->email,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $this->labelFor($subject),
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Filtered, paginated audit log for the admin UI (Section 8) — by
     * causer, subject (user), event, and date range.
     *
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function search(Request $request): LengthAwarePaginator
    {
        return AuditLog::query()
            ->when($request->filled('event'), fn ($query) => $query->where('event', $request->string('event')->toString()))
            ->when($request->string('search')->trim()->isNotEmpty(), function ($query) use ($request) {
                $term = '%'.$request->string('search')->trim()->toString().'%';

                $query->where(fn ($query) => $query
                    ->whereLike('event', $term)
                    ->orWhereLike('causer_name', $term)
                    ->orWhereLike('causer_email', $term)
                    ->orWhereLike('subject_label', $term)
                    ->orWhereLike('ip_address', $term));
            })
            ->when($request->filled('user_id'), function ($query) use ($request) {
                $userId = $request->integer('user_id');

                $query->where(fn ($query) => $query
                    ->where('causer_id', $userId)
                    ->orWhere(fn ($query) => $query
                        ->where('subject_type', (new User)->getMorphClass())
                        ->where('subject_id', $userId)));
            })
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('to')))
            ->latest('created_at')
            ->paginate(min($request->integer('per_page', 25), 100));
    }

    private function labelFor(?Model $subject): ?string
    {
        if (! $subject) {
            return null;
        }

        return match (true) {
            $subject instanceof User => "{$subject->name} <{$subject->email}>",
            default => (string) $subject->getKey(),
        };
    }
}
