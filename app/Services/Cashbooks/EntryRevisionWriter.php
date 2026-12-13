<?php

namespace App\Services\Cashbooks;

use App\Models\Business;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Firms\FirmChangeAlerts;
use App\Support\Audit\HashChain;
use Illuminate\Support\Facades\DB;

/**
 * Appends to the tamper-evident revision chain (one chain per business). Must run
 * inside a transaction: the business row is locked so two writers cannot fork the chain.
 */
class EntryRevisionWriter
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(Entry $entry, string $action, array $changes, ?int $actorId, ?string $ip = null): EntryRevision
    {
        DB::table('businesses')->where('id', $entry->business_id)->lockForUpdate()->value('id');

        $previous = EntryRevision::query()->where('business_id', $entry->business_id)->orderByDesc('id')->value('hash');
        $createdAt = now()->utc()->format('Y-m-d H:i:s');

        $payload = self::payload($entry->business_id, $entry->id, $entry->version, $action, $changes, $actorId, $createdAt);

        $revision = EntryRevision::create([
            'business_id' => $entry->business_id,
            'entry_id' => $entry->id,
            'version' => $entry->version,
            'action' => $action,
            'changes' => $changes,
            'actor_id' => $actorId,
            'ip' => $ip,
            'prev_hash' => $previous,
            'hash' => HashChain::hash($previous, $payload),
            'created_at' => $createdAt,
        ]);

        $this->audit($entry, $revision, $action, $changes, $actorId, $ip);

        return $revision;
    }

    /**
     * Also writes the change to the audit log, so the business owner and platform admins see who did
     * what.
     *
     * @param  array<string, mixed>  $changes
     */
    private function audit(Entry $entry, EntryRevision $revision, string $action, array $changes, ?int $actorId, ?string $ip): void
    {
        $actor = $actorId === null ? null : User::query()->find($actorId);
        $business = Business::query()->find($entry->business_id);
        $type = $entry->type instanceof \BackedEnum ? $entry->type->value : (string) $entry->type;

        app(AuditLogService::class)->record("entry.{$action}", $actor, $business, array_filter([
            'entry' => $entry->ulid,
            // the full before/after lives in the revision chain
            'revision' => $revision->id,
            'book_id' => $entry->book_id,
            'type' => $type,
            'amount_minor' => $entry->amount_minor,
            'currency' => $entry->currency,
            'remarks' => $entry->remarks === null ? null : mb_substr($entry->remarks, 0, 120),
            'changed' => $action === 'updated' ? array_values(array_slice(array_keys((array) ($changes['after'] ?? [])), 0, 12)) : null,
        ], fn ($v) => $v !== null), $ip);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public static function payload(int $businessId, int $entryId, int $version, string $action, array $changes, ?int $actorId, string $createdAt): array
    {
        return [
            'business_id' => $businessId,
            'entry_id' => $entryId,
            'version' => $version,
            'action' => $action,
            'changes' => $changes,
            'actor_id' => $actorId,
            'created_at' => $createdAt,
        ];
    }
}
