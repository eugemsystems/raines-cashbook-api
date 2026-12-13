<?php

namespace App\Services\Reconciliation;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\BankStatement;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\Reconciliation;
use App\Models\ReconciliationMatch;
use App\Models\StatementLine;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Cashbooks\EntryService;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\InvalidAmountException;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Statements, matching and the reconciliation lifecycle. Amounts are signed minor units of the account's currency
 * (money in +, money out -). A reconciled entry is locked by EntryService until the reconciliation is reopened.
 */
class ReconciliationService
{
    public const AUTO_CONFIRM_AT = 0.95;

    public function __construct(
        private readonly MatchEngine $engine,
        private readonly EntryService $entries,
        private readonly AmountParser $parser,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  period_start, period_end, opening_balance, closing_balance, lines[{date, description, reference, amount, balance}]
     * @return array{statement: BankStatement, imported: int, duplicates: int}
     */
    public function createStatement(Business $business, User $actor, MoneyAccount $account, array $data, string $source = 'manual', ?string $ip = null): array
    {
        $currency = Currency::of($account->currency);

        return DB::transaction(function () use ($business, $actor, $account, $data, $source, $ip, $currency): array {
            $statement = BankStatement::create([
                'business_id' => $business->id, 'money_account_id' => $account->id,
                'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
                'opening_balance_minor' => $this->minor((string) ($data['opening_balance'] ?? '0'), $currency, 'opening_balance'),
                'closing_balance_minor' => $this->minor((string) $data['closing_balance'], $currency, 'closing_balance'),
                'source' => $source, 'status' => 'open', 'imported_by' => $actor->id,
            ]);

            $seen = [];
            $rows = [];
            $now = now()->toDateTimeString();

            foreach ((array) ($data['lines'] ?? []) as $i => $row) {
                $amount = $this->minorOrNull((string) ($row['amount'] ?? ''), $currency);

                if ($amount === null || $amount === 0) {
                    throw ValidationException::withMessages(["lines.{$i}.amount" => 'Enter a non-zero amount (credits positive, debits negative).']);
                }

                $balance = blank($row['balance'] ?? null) ? null : $this->minorOrNull((string) $row['balance'], $currency);
                $description = mb_substr(trim((string) ($row['description'] ?? '')), 0, 500);
                $date = (string) $row['date'];
                $base = sha1(implode('|', [$account->id, $date, $amount, mb_strtolower($description), $balance ?? '']));
                $seen[$base] = ($seen[$base] ?? 0) + 1; // identical lines inside one file are genuine repeats: number them
                $fingerprint = sha1($base.'#'.$seen[$base]);

                $rows[$fingerprint] = [
                    'ulid' => (string) Str::ulid(), 'business_id' => $business->id, 'statement_id' => $statement->id, 'money_account_id' => $account->id,
                    'posted_on' => $date, 'description' => $description, 'reference' => blank($row['reference'] ?? null) ? null : mb_substr((string) $row['reference'], 0, 120),
                    'amount_minor' => $amount, 'balance_after_minor' => $balance, 'fingerprint' => $fingerprint, 'match_status' => 'unmatched',
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }

            // Lines already imported from an earlier statement are skipped. One lookup and one insert per 500 lines, not per line.
            $imported = 0;

            // The unique (account, fingerprint) index drops lines imported before: no lookup per line needed.
            foreach (array_chunk(array_values($rows), 1000) as $chunk) {
                $imported += StatementLine::query()->insertOrIgnore($chunk);
            }

            $duplicates = count((array) ($data['lines'] ?? [])) - $imported;

            $this->audit->record('reconciliation.statement.imported', $actor, $business, ['statement' => $statement->ulid, 'lines' => $imported, 'duplicates' => $duplicates], $ip);

            return ['statement' => $statement, 'imported' => $imported, 'duplicates' => $duplicates];
        });
    }

    private function minorOrNull(string $input, Currency $currency): ?int
    {
        try {
            return $this->parser->parse($input, $currency, true);
        } catch (InvalidAmountException) {
            return null;
        }
    }

    private function minor(string $input, Currency $currency, string $field): int
    {
        return $this->minorOrNull($input, $currency) ?? throw ValidationException::withMessages([$field => 'Enter a valid amount.']);
    }

    public function start(Business $business, User $actor, BankStatement $statement, ?string $ip = null): Reconciliation
    {
        return DB::transaction(function () use ($business, $actor, $statement, $ip): Reconciliation {
            if (Reconciliation::query()->where('statement_id', $statement->id)->whereIn('status', ['draft', 'in_progress', 'reopened'])->exists()) {
                throw new BusinessRuleException('reconciliation_exists', 'This statement already has a reconciliation in progress.');
            }

            if ($statement->status === 'reconciled') {
                throw new BusinessRuleException('statement_reconciled', 'This statement has been reconciled. Reopen its reconciliation instead.');
            }

            $rec = Reconciliation::create([
                'business_id' => $business->id, 'money_account_id' => $statement->money_account_id, 'statement_id' => $statement->id,
                'status' => 'draft', 'statement_closing_minor' => $statement->closing_balance_minor, 'created_by' => $actor->id,
            ]);
            $this->audit->record('reconciliation.started', $actor, $business, ['reconciliation' => $rec->ulid], $ip);

            return $rec;
        });
    }

    /**
     * Runs the matcher over open lines; stores suggestions (and confirms near-certain ones when asked).
     *
     * @return array{suggested: int, confirmed: int}
     */
    public function autoMatch(Business $business, Reconciliation $rec, bool $autoConfirm = false): array
    {
        $this->assertOpen($rec);

        return DB::transaction(function () use ($business, $rec, $autoConfirm): array {
            $statement = BankStatement::query()->findOrFail($rec->statement_id);
            // Plain rows rather than models: a statement can have 100 000 lines and entries.
            $lines = DB::table('statement_lines')->where('statement_id', $statement->id)->whereIn('match_status', ['unmatched', 'suggested'])->orderBy('posted_on')->orderBy('id')->get(['id', 'posted_on', 'amount_minor', 'description', 'reference']);

            if (ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->where('status', 'suggested')->exists()) {
                foreach ($lines->pluck('id')->chunk(2000) as $ids) {
                    ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->where('status', 'suggested')->whereIn('statement_line_id', $ids)->delete();
                }
            }

            $taken = $this->allocated($rec->money_account_id);
            $from = CarbonImmutable::parse($statement->period_start->toDateString())->subDays(10)->startOfDay();
            $to = CarbonImmutable::parse($statement->period_end->toDateString())->addDays(10)->endOfDay();

            $tz = (string) config('app.timezone', 'UTC');
            $entries = [];

            foreach (DB::table('entries')->leftJoin('contacts', 'contacts.id', '=', 'entries.contact_id')
                ->where('entries.business_id', $business->id)->where('entries.account_id', $rec->money_account_id)->whereNull('entries.reconciliation_id')->whereNull('entries.deleted_at')
                ->whereBetween('entries.entry_at', [$from->utc()->toDateTimeString(), $to->utc()->toDateTimeString()])
                ->select(['entries.id', 'entries.type', 'entries.amount_minor', 'entries.entry_at', 'entries.remarks', 'contacts.name as contact_name'])->cursor() as $e) {
                if (($taken[$e->id] ?? 0) >= $e->amount_minor) {
                    continue;
                }

                $entries[] = [
                    'id' => (int) $e->id,
                    'date' => CarbonImmutable::parse($e->entry_at, $tz)->setTimezone($business->timezone)->toDateString(),
                    'amount' => (int) $e->type === EntryType::CashIn->value ? (int) $e->amount_minor : -(int) $e->amount_minor,
                    'text' => trim(($e->remarks ?? '').' '.$e->contact_name),
                ];
            }

            $pairs = $this->engine->suggest(
                $lines->map(fn (object $l): array => ['id' => (int) $l->id, 'date' => substr((string) $l->posted_on, 0, 10), 'amount' => (int) $l->amount_minor, 'text' => (string) $l->description, 'ref' => $l->reference])->values()->all(),
                $entries,
                ['days' => (int) config('reconciliation.match_days', 3), 'tolerance' => (float) config('reconciliation.amount_tolerance', 0.02)],
            );

            $suggested = 0;
            $confirmed = 0;
            $rows = [];
            $now = now()->toDateTimeString();

            foreach ($pairs as $p) {
                foreach ($p['allocations'] as $a) {
                    $sure = $autoConfirm && $p['method'] === 'exact' && $p['confidence'] >= self::AUTO_CONFIRM_AT;
                    $rows[] = ['statement_line_id' => $p['line_id'], 'entry_id' => $a['entry_id'], 'business_id' => $business->id, 'reconciliation_id' => $rec->id, 'allocated_minor' => $a['allocated'], 'method' => $p['method'], 'confidence' => $p['confidence'], 'status' => $sure ? 'confirmed' : 'suggested', 'created_at' => $now, 'updated_at' => $now];
                    $sure ? $confirmed++ : $suggested++;
                }
            }

            // One upsert per 500 pairs: a row-by-row updateOrCreate opens a savepoint each, which exhausts Postgres locks on big statements.
            foreach (array_chunk($rows, 500) as $chunk) {
                ReconciliationMatch::query()->upsert($chunk, ['statement_line_id', 'entry_id'], ['business_id', 'reconciliation_id', 'allocated_minor', 'method', 'confidence', 'status', 'updated_at']);
            }

            $this->refresh($rec);

            return ['suggested' => $suggested, 'confirmed' => $confirmed];
        });
    }

    public function addMatch(Business $business, User $actor, Reconciliation $rec, StatementLine $line, Entry $entry, ?int $allocatedMinor = null, ?string $ip = null): ReconciliationMatch
    {
        $this->assertOpen($rec);

        return DB::transaction(function () use ($business, $actor, $rec, $line, $entry, $allocatedMinor, $ip): ReconciliationMatch {
            $this->assertSameAccount($rec, $line, $entry);
            StatementLine::query()->whereKey($line->id)->lockForUpdate()->first(); // serialise two matches against the same bank line
            $entry = Entry::query()->forBusiness($business)->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reconciliation_id !== null) {
                throw new BusinessRuleException('entry_reconciled', 'That entry is already reconciled.');
            }

            if (($line->amount_minor <=> 0) !== ($this->signed($entry) <=> 0)) {
                throw new BusinessRuleException('match_direction', 'A credit can only match money-in entries and a debit money-out entries.');
            }

            $lineLeft = abs($line->amount_minor) - abs($this->lineAllocated($line->id));
            $entryLeft = $entry->amount_minor - ($this->allocated($rec->money_account_id)[$entry->id] ?? 0);
            $abs = $allocatedMinor === null ? min($lineLeft, $entryLeft) : abs($allocatedMinor);

            if ($abs <= 0) {
                throw new BusinessRuleException('match_allocation', 'There is nothing left to match on that line or entry.');
            }

            if ($abs > $lineLeft || $abs > $entryLeft) {
                throw new BusinessRuleException('match_allocation', 'That is more than the line or entry has left to match.');
            }

            $match = ReconciliationMatch::query()->updateOrCreate(
                ['statement_line_id' => $line->id, 'entry_id' => $entry->id],
                ['business_id' => $business->id, 'reconciliation_id' => $rec->id, 'allocated_minor' => ($line->amount_minor > 0 ? 1 : -1) * $abs, 'method' => 'manual', 'confidence' => 1, 'status' => 'confirmed'],
            );
            $this->refresh($rec);
            $this->audit->record('reconciliation.match.added', $actor, $business, ['reconciliation' => $rec->ulid, 'line' => $line->ulid, 'entry' => $entry->ulid], $ip);

            return $match;
        });
    }

    public function setMatchStatus(Reconciliation $rec, ReconciliationMatch $match, string $status): ReconciliationMatch
    {
        $this->assertOpen($rec);

        return DB::transaction(function () use ($rec, $match, $status): ReconciliationMatch {
            if ($status === 'confirmed') {
                $entry = Entry::query()->whereKey($match->entry_id)->first() ?? throw new BusinessRuleException('entry_gone', 'That entry no longer exists.');
                $others = (int) ReconciliationMatch::query()->where('entry_id', $entry->id)->where('status', 'confirmed')->where('id', '!=', $match->id)->sum(DB::raw('abs(allocated_minor)'));

                if ($others + abs($match->allocated_minor) > $entry->amount_minor) {
                    throw new BusinessRuleException('match_allocation', 'That entry is already matched to something else.');
                }
            }

            $match->update(['status' => $status]);
            $this->refresh($rec);

            return $match;
        });
    }

    public function deleteMatch(Reconciliation $rec, ReconciliationMatch $match): void
    {
        $this->assertOpen($rec);
        DB::transaction(function () use ($rec, $match): void {
            $entryId = $match->entry_id;
            $match->delete();
            $this->refresh($rec);
            // The entry has no match left in this reconciliation, so refresh() no longer sees it: clear it here.
            $left = (int) ReconciliationMatch::query()->where('entry_id', $entryId)->where('status', 'confirmed')->sum(DB::raw('abs(allocated_minor)'));
            $amount = (int) Entry::query()->whereKey($entryId)->value('amount_minor');
            $left >= $amount || Entry::query()->whereKey($entryId)->whereNull('reconciliation_id')->update(['cleared_at' => null]);
        });
    }

    public function setIgnored(Reconciliation $rec, StatementLine $line, bool $ignored): StatementLine
    {
        $this->assertOpen($rec);

        if ($ignored && $this->lineAllocated($line->id) !== 0) {
            throw new BusinessRuleException('line_matched', 'Remove the line\'s matches before ignoring it.');
        }

        $line->update(['match_status' => $ignored ? 'ignored' : 'unmatched']);
        $this->refresh($rec);

        return $line->refresh();
    }

    /**
     * Books a statement line as a new entry (bank fee, interest, a payment never recorded) and matches it.
     *
     * @param  array<string, mixed>  $data  category_id, contact_id, payment_mode_id, remarks
     */
    public function createEntryFromLine(Business $business, User $actor, Reconciliation $rec, StatementLine $line, Book $book, array $data, ?string $ip = null): Entry
    {
        $this->assertOpen($rec);

        return DB::transaction(function () use ($business, $actor, $rec, $line, $book, $data, $ip): Entry {
            $line = StatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();

            if ($line->statement_id !== $rec->statement_id) {
                throw new BusinessRuleException('line_not_in_statement', 'That line belongs to another statement.');
            }

            if (in_array($line->match_status, ['matched', 'created_entry'], true) || $this->lineAllocated($line->id) !== 0) {
                throw new BusinessRuleException('line_matched', 'That line is already matched.');
            }

            $account = MoneyAccount::query()->forBusiness($business)->findOrFail($rec->money_account_id);
            $entry = $this->entries->create($business, $actor, $book, [
                'type' => $line->amount_minor > 0 ? 'in' : 'out',
                'amount' => (new Money(abs($line->amount_minor), Currency::of($account->currency)))->toDecimalString(),
                'entry_at' => $line->posted_on->toDateString().' 12:00:00',
                'account_id' => $account->ulid,
                'remarks' => $data['remarks'] ?? mb_substr($line->description, 0, 1000),
            ] + array_filter(array_intersect_key($data, array_flip(['category_id', 'contact_id', 'payment_mode_id', 'tax_code_id'])), fn ($v): bool => $v !== null), $ip, 'statement');

            ReconciliationMatch::create(['business_id' => $business->id, 'reconciliation_id' => $rec->id, 'statement_line_id' => $line->id, 'entry_id' => $entry->id, 'allocated_minor' => $line->amount_minor, 'method' => 'manual', 'confidence' => 1, 'status' => 'confirmed']);
            $line->update(['match_status' => 'created_entry']);
            $this->refresh($rec);
            $this->audit->record('reconciliation.entry.created', $actor, $business, ['reconciliation' => $rec->ulid, 'line' => $line->ulid, 'entry' => $entry->ulid], $ip);

            return $entry;
        });
    }

    /**
     * variance = statement closing - (account opening balance + signed sum of cleared entries).
     *
     * @return array{statement_closing_minor: int, opening_minor: int, cleared_minor: int, cleared_balance_minor: int, variance_minor: int, unresolved_lines: int}
     */
    public function variance(Reconciliation $rec): array
    {
        $account = MoneyAccount::query()->findOrFail($rec->money_account_id);
        $cleared = (int) Entry::query()->where('account_id', $account->id)->whereNotNull('cleared_at')
            ->selectRaw('coalesce(sum(case when type = ? then amount_minor else -amount_minor end), 0) as s', [EntryType::CashIn->value])->value('s');
        $closing = (int) BankStatement::query()->whereKey($rec->statement_id)->value('closing_balance_minor');
        $unresolved = StatementLine::query()->where('statement_id', $rec->statement_id)->whereIn('match_status', ['unmatched', 'suggested'])->count();

        return [
            'statement_closing_minor' => $closing, 'opening_minor' => $account->opening_balance_minor, 'cleared_minor' => $cleared,
            'cleared_balance_minor' => $account->opening_balance_minor + $cleared, 'variance_minor' => $closing - ($account->opening_balance_minor + $cleared), 'unresolved_lines' => $unresolved,
        ];
    }

    /**
     * Completes the reconciliation: needs zero variance, or `$adjustment` (book + category) to book the difference as an entry.
     *
     * @param  array{book: Book, category_id?: string|null, remarks?: string|null}|null  $adjustment
     */
    public function complete(Business $business, User $actor, Reconciliation $rec, ?array $adjustment = null, ?string $ip = null): Reconciliation
    {
        $this->assertOpen($rec);

        return DB::transaction(function () use ($business, $actor, $rec, $adjustment, $ip): Reconciliation {
            $rec = Reconciliation::query()->whereKey($rec->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($rec);
            $this->refresh($rec);
            $v = $this->variance($rec);

            if ($v['unresolved_lines'] > 0) {
                throw new BusinessRuleException('unresolved_lines', "{$v['unresolved_lines']} statement line(s) still need a match or to be ignored.");
            }

            if ($v['variance_minor'] !== 0) {
                if ($adjustment === null) {
                    throw new BusinessRuleException('variance_not_zero', 'The statement and the cashbook differ by '.$v['variance_minor'].' (minor units). Fix the difference or book an adjustment.');
                }

                $account = MoneyAccount::query()->forBusiness($business)->findOrFail($rec->money_account_id);
                $diff = $v['variance_minor'];
                $entry = $this->entries->create($business, $actor, $adjustment['book'], [
                    'type' => $diff > 0 ? 'in' : 'out',
                    'amount' => (new Money(abs($diff), Currency::of($account->currency)))->toDecimalString(),
                    'entry_at' => BankStatement::query()->findOrFail($rec->statement_id)->period_end->toDateString().' 12:00:00',
                    'account_id' => $account->ulid,
                    'remarks' => $adjustment['remarks'] ?? 'Reconciliation adjustment',
                ] + (blank($adjustment['category_id'] ?? null) ? [] : ['category_id' => $adjustment['category_id']]), $ip, 'statement');
                Entry::query()->whereKey($entry->id)->update(['cleared_at' => now()]);
                $this->audit->record('reconciliation.adjustment', $actor, $business, ['reconciliation' => $rec->ulid, 'entry' => $entry->ulid, 'minor' => $diff], $ip);
                $v = $this->variance($rec);
            }

            Entry::query()->where('account_id', $rec->money_account_id)->whereNotNull('cleared_at')->whereNull('reconciliation_id')->update(['reconciliation_id' => $rec->id]);
            ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->where('status', 'suggested')->delete();
            $rec->forceFill(['status' => 'completed', 'cleared_balance_minor' => $v['cleared_balance_minor'], 'variance_minor' => $v['variance_minor'], 'completed_by' => $actor->id, 'completed_at' => now()])->save();
            BankStatement::query()->whereKey($rec->statement_id)->update(['status' => 'reconciled']);
            $this->audit->record('reconciliation.completed', $actor, $business, ['reconciliation' => $rec->ulid], $ip);

            return $rec;
        });
    }

    /**
     * Gives up on matching a statement: the matches are thrown away and the statement goes back to "not started".
     * Entries you recorded or created from its lines stay. A completed reconciliation has to be reopened first.
     */
    public function cancel(Business $business, User $actor, Reconciliation $rec, ?string $ip = null): void
    {
        DB::transaction(function () use ($business, $actor, $rec, $ip): void {
            $rec = Reconciliation::query()->whereKey($rec->id)->lockForUpdate()->firstOrFail();

            if ($rec->status === 'completed') {
                throw new BusinessRuleException('already_completed', 'This reconciliation is finished. Reopen it first if you need to undo it.');
            }

            Entry::query()->where('reconciliation_id', $rec->id)->update(['reconciliation_id' => null]);
            BankStatement::query()->whereKey($rec->statement_id)->update(['status' => 'open']);
            $this->audit->record('reconciliation.cancelled', $actor, $business, ['reconciliation' => $rec->ulid], $ip);
            $rec->delete();
        });
    }

    /** Only the latest completed reconciliation of an account can be reopened (older ones would leave gaps). */
    public function reopen(Business $business, User $actor, Reconciliation $rec, ?string $ip = null): Reconciliation
    {
        return DB::transaction(function () use ($business, $actor, $rec, $ip): Reconciliation {
            $rec = Reconciliation::query()->whereKey($rec->id)->lockForUpdate()->firstOrFail();

            if ($rec->status !== 'completed') {
                throw new BusinessRuleException('not_completed', 'Only a completed reconciliation can be reopened.');
            }

            $latest = Reconciliation::query()->where('money_account_id', $rec->money_account_id)->where('status', 'completed')->max('id');

            if ((int) $latest !== $rec->id) {
                throw new BusinessRuleException('not_latest', 'Reopen the most recent reconciliation of this account first.');
            }

            Entry::query()->where('reconciliation_id', $rec->id)->update(['reconciliation_id' => null]);
            $rec->forceFill(['status' => 'reopened', 'completed_at' => null, 'completed_by' => null])->save();
            BankStatement::query()->whereKey($rec->statement_id)->update(['status' => 'open']);
            $this->audit->record('reconciliation.reopened', $actor, $business, ['reconciliation' => $rec->ulid], $ip);

            return $rec;
        });
    }

    /** Recomputes line statuses and entry cleared flags from the confirmed matches (matches on deleted entries do not count). */
    public function refresh(Reconciliation $rec): void
    {
        // Plain rows, not models: a statement can have 100 000 lines.
        $confirmedSum = [];
        $hasSuggested = [];
        $anyMatch = false;

        foreach (DB::table('reconciliation_matches')->where('reconciliation_matches.reconciliation_id', $rec->id)
            ->join('entries', 'entries.id', '=', 'reconciliation_matches.entry_id')->whereNull('entries.deleted_at')
            ->select(['reconciliation_matches.statement_line_id', 'reconciliation_matches.status', 'reconciliation_matches.allocated_minor'])->cursor() as $m) {
            $anyMatch = true;
            $m->status === 'confirmed' && $confirmedSum[$m->statement_line_id] = ($confirmedSum[$m->statement_line_id] ?? 0) + (int) $m->allocated_minor;
            $m->status === 'suggested' && $hasSuggested[$m->statement_line_id] = true;
        }

        $changes = [];

        foreach (DB::table('statement_lines')->where('statement_id', $rec->statement_id)->where('match_status', '!=', 'ignored')->select(['id', 'amount_minor', 'match_status'])->cursor() as $line) {
            $status = ($confirmedSum[$line->id] ?? 0) === (int) $line->amount_minor
                ? ($line->match_status === 'created_entry' ? 'created_entry' : 'matched')
                : (isset($hasSuggested[$line->id]) ? 'suggested' : 'unmatched');

            $status === $line->match_status || $changes[$status][] = $line->id;
        }

        // Set in batches per new status: thousands of single-row updates are slow on a big statement.
        foreach ($changes as $status => $ids) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                StatementLine::query()->whereIn('id', $chunk)->update(['match_status' => $status]);
            }
        }

        $entryIds = ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->pluck('entry_id')->unique();
        $totals = collect();

        foreach ($entryIds->chunk(2000) as $ids) {
            $totals = $totals->union(ReconciliationMatch::query()->whereIn('entry_id', $ids)->where('status', 'confirmed')->selectRaw('entry_id, sum(abs(allocated_minor)) as s')->groupBy('entry_id')->pluck('s', 'entry_id'));
        }

        $clear = [];
        $unclear = [];

        foreach ($entryIds->chunk(2000) as $ids) {
            foreach (Entry::query()->whereIn('id', $ids)->whereNull('reconciliation_id')->get(['id', 'amount_minor', 'cleared_at']) as $e) {
                $full = (int) ($totals[$e->id] ?? 0) >= $e->amount_minor;

                if ($full !== ($e->cleared_at !== null)) {
                    $full ? $clear[] = $e->id : $unclear[] = $e->id;
                }
            }
        }

        foreach (array_chunk($clear, 1000) as $chunk) {
            Entry::query()->whereIn('id', $chunk)->update(['cleared_at' => now()]);
        }

        foreach (array_chunk($unclear, 1000) as $chunk) {
            Entry::query()->whereIn('id', $chunk)->update(['cleared_at' => null]);
        }

        $rec->status === 'draft' && $anyMatch && $rec->update(['status' => 'in_progress']);
    }

    /** @return array<int, int> entry id => confirmed allocated (absolute) minor units */
    private function allocated(int $accountId): array
    {
        return ReconciliationMatch::query()->join('entries', 'entries.id', '=', 'reconciliation_matches.entry_id')
            ->where('entries.account_id', $accountId)->where('reconciliation_matches.status', 'confirmed')
            ->selectRaw('reconciliation_matches.entry_id as e, sum(abs(reconciliation_matches.allocated_minor)) as s')->groupBy('reconciliation_matches.entry_id')->pluck('s', 'e')
            ->map(fn ($v): int => (int) $v)->all();
    }

    private function lineAllocated(int $lineId): int
    {
        return (int) ReconciliationMatch::query()->where('statement_line_id', $lineId)->where('status', 'confirmed')->sum('allocated_minor');
    }

    public function signed(Entry $e): int
    {
        return $e->type === EntryType::CashIn ? $e->amount_minor : -$e->amount_minor;
    }

    private function assertOpen(Reconciliation $rec): void
    {
        if (! in_array($rec->status, ['draft', 'in_progress', 'reopened'], true)) {
            throw new BusinessRuleException('reconciliation_closed', 'This reconciliation is completed. Reopen it to change it.');
        }
    }

    private function assertSameAccount(Reconciliation $rec, StatementLine $line, Entry $entry): void
    {
        if ($line->statement_id !== $rec->statement_id || $entry->account_id !== $rec->money_account_id) {
            throw ValidationException::withMessages(['entry_id' => 'The line and the entry must belong to this reconciliation\'s statement and account.']);
        }
    }
}
