<?php

namespace App\Services\Cashbooks;

use App\Models\Business;
use App\Models\EntryRevision;
use App\Support\Audit\HashChain;

/** Recomputes a business's revision chain and reports the first row that no longer verifies. */
class LedgerAuditVerifier
{
    /**
     * @return array{valid: bool, checked: int, first_break_revision_id: int|null}
     */
    public function verify(Business $business): array
    {
        $previous = null;
        $checked = 0;

        $rows = EntryRevision::query()->where('business_id', $business->id)->orderBy('id')->lazyById(1000);

        foreach ($rows as $row) {
            $payload = EntryRevisionWriter::payload(
                $row->business_id, $row->entry_id, $row->version, $row->action, $row->changes, $row->actor_id,
                (string) $row->getRawOriginal('created_at'),
            );

            if ($row->prev_hash !== $previous || ! hash_equals(HashChain::hash($previous, $payload), $row->hash)) {
                return ['valid' => false, 'checked' => $checked, 'first_break_revision_id' => $row->id];
            }

            $previous = $row->hash;
            $checked++;
        }

        return ['valid' => true, 'checked' => $checked, 'first_break_revision_id' => null];
    }
}
