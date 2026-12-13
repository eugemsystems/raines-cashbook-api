<?php

namespace App\Services\Businesses;

use App\Models\AuditLog;
use App\Models\Book;
use App\Models\Business;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * "Who did what" in a business, written in plain words, from the audit log. Used by the business owner's Activity
 * page (everything in the business) and the firm's Activity tab (only what the firm's staff did, in any client).
 */
class ActivityLog
{
    private const EVENTS = [
        'entry.created' => 'Added an entry',
        'entry.updated' => 'Changed an entry',
        'entry.deleted' => 'Deleted an entry',
        'entry.restored' => 'Restored an entry',
        'entry.moved' => 'Moved an entry',
        'book.created' => 'Added a cashbook',
        'book.updated' => 'Changed a cashbook',
        'book.archived' => 'Archived a cashbook',
        'book.unarchived' => 'Brought back a cashbook',
        'book.deleted' => 'Deleted a cashbook',
        'book.duplicated' => 'Copied a cashbook',
        'business.member.updated' => 'Changed a team member',
        'business.member.removed' => 'Removed a team member',
        'business.invitation.created' => 'Invited someone to the team',
        'business.invitation.accepted' => 'Joined the team',
        'business.invitation.revoked' => 'Cancelled an invitation',
        'business.ownership.transferred' => 'Handed the business to someone else',
        'import.committed' => 'Imported entries',
        'import.undone' => 'Undid an import',
        'reconciliation.completed' => 'Finished a bank match',
        'reconciliation.started' => 'Started a bank match',
        'rule.created' => 'Added an auto-fill rule',
        'rule.updated' => 'Changed an auto-fill rule',
        'rule.deleted' => 'Deleted an auto-fill rule',
        'report.created' => 'Made a report',
        'business.backup.created' => 'Downloaded a backup',
        'business.currency_relabelled' => 'Relabelled the main currency (amounts not converted)',
    ];

    /** Everything that happened in one business. */
    public function forBusiness(Business $business, ?int $personId, int $page): LengthAwarePaginator
    {
        $q = AuditLog::query()->where('subject_type', $business->getMorphClass())->where('subject_id', $business->id)
            ->when($personId !== null, fn (Builder $w) => $w->where('causer_id', $personId));

        return $this->present($q, $page);
    }

    /** @param  Builder<AuditLog>  $q */
    private function present(Builder $q, int $page): LengthAwarePaginator
    {
        $logs = $q->orderByDesc('id')->paginate(50, ['*'], 'page', max(1, $page));
        $items = collect($logs->items());
        $businesses = Business::query()->whereIn('id', $items->pluck('subject_id')->filter()->unique())->get(['id', 'ulid', 'name'])->keyBy('id');
        $books = Book::query()->whereIn('id', $items->map(fn (AuditLog $l) => $l->properties['book_id'] ?? null)->filter()->unique())->pluck('name', 'id');
        $logs->setCollection($items->map(fn (AuditLog $l): array => $this->row($l, $businesses, $books)));

        return $logs;
    }

    /**
     * @param  Collection<int, Business>  $businesses
     * @param  Collection<int, string>  $books
     * @return array<string, mixed>
     */
    private function row(AuditLog $l, Collection $businesses, Collection $books): array
    {
        $p = (array) $l->properties;
        $business = $businesses->get($l->subject_id);
        $details = [];
        if (isset($p['amount_minor'], $p['currency'])) {
            $type = (string) ($p['type'] ?? '');
            $details[] = in_array($type, ['2', 'out'], true) ? 'Cash out' : (in_array($type, ['1', 'in'], true) ? 'Cash in' : 'Amount');
            $details[count($details) - 1] .= ' '.number_format(((int) $p['amount_minor']) / 100, 2).' '.$p['currency'];
        }

        if (isset($p['book_id']) && $books->has($p['book_id'])) {
            $details[] = 'in '.$books[$p['book_id']];
        } elseif (isset($p['name'])) {
            $details[] = (string) $p['name'];
        }

        if (! empty($p['remarks'])) {
            $details[] = '"'.$p['remarks'].'"';
        }

        if (! empty($p['changed'])) {
            $details[] = 'changed: '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', (string) $f), (array) $p['changed']));
        }

        if (isset($p['access'])) {
            $details[] = $p['access'] === 'view' ? 'view only' : 'can edit';
        }

        return [
            'id' => $l->id,
            'event' => $l->event,
            'what' => self::EVENTS[$l->event] ?? ucfirst(str_replace(['.', '_'], ' ', $l->event)),
            'details' => implode(' · ', $details),
            'who' => ['id' => $l->causer_id, 'name' => $l->causer_name, 'email' => $l->causer_email],
            'firm' => null,
            'business' => $business === null ? null : ['id' => $business->ulid, 'name' => $business->name],
            'at' => $l->created_at?->toIso8601String(),
        ];
    }
}
