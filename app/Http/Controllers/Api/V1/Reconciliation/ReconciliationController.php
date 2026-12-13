<?php

namespace App\Http\Controllers\Api\V1\Reconciliation;

use App\Enums\EntryType;
use App\Http\Controllers\Controller;
use App\Models\BankStatement;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\Reconciliation;
use App\Models\ReconciliationMatch;
use App\Models\StatementLine;
use App\Services\Businesses\BusinessAccess;
use App\Services\Reconciliation\ReconciliationService;
use App\Services\Reconciliation\StatementCsvReader;
use App\Services\Rules\RuleEngine;
use App\Support\Money\AmountParser;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bank statements and reconciliation. Everything here needs the `reconcile` capability (owner, admin, accountant). */
class ReconciliationController extends Controller
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly ReconciliationService $service,
        private readonly StatementCsvReader $csv,
        private readonly AmountParser $parser,
    ) {}

    public function statements(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $rows = BankStatement::query()->forBusiness($business)->orderByDesc('period_end')->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (BankStatement $s): array => $this->statement($s))]);
    }

    public function storeStatement(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $max = (int) config('reconciliation.max_statement_lines', 5000);
        $data = $request->validate([
            'account_id' => ['required', 'string', 'max:40'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'opening_balance' => ['sometimes', 'nullable', 'string', 'max:40'],
            'closing_balance' => ['required', 'string', 'max:40'],
            'lines' => ['required_without:file', 'array', 'max:'.$max],
            'lines.*.date' => ['required', 'date_format:Y-m-d'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.reference' => ['nullable', 'string', 'max:120'],
            'lines.*.amount' => ['required', 'string', 'max:40'],
            'lines.*.balance' => ['nullable', 'string', 'max:40'],
            'file' => ['required_without:lines', 'file', 'max:5120', 'extensions:csv,txt'],
            'mapping' => ['sometimes', 'array'],
            'mapping.*' => ['string', 'max:100'],
            'date_format' => ['sometimes', 'string', 'max:20'],
        ]);

        $account = MoneyAccount::query()->forBusiness($business)->where('ulid', (string) $data['account_id'])->firstOrFail();

        if ($request->hasFile('file')) {
            $data['lines'] = $this->csv->read($request->file('file'), (array) ($data['mapping'] ?? []), (string) ($data['date_format'] ?? 'auto'), $max)['lines'];
        }

        $result = $this->service->createStatement($business, $request->user(), $account, $data, $request->hasFile('file') ? 'upload' : 'manual', $request->ip());

        return response()->json(['data' => $this->statement($result['statement']) + ['imported' => $result['imported'], 'duplicates' => $result['duplicates']]], 201);
    }

    public function showStatement(Request $request, Business $business, string $statement): JsonResponse
    {
        $this->authorise($request, $business);
        $s = BankStatement::query()->forBusiness($business)->where('ulid', $statement)->firstOrFail();
        $account = MoneyAccount::query()->findOrFail($s->money_account_id);
        $lines = StatementLine::query()->where('statement_id', $s->id)->orderBy('posted_on')->orderBy('id')->get();

        return response()->json(['data' => $this->statement($s) + ['lines' => $lines->map(fn (StatementLine $l): array => $this->line($l, $account))]]);
    }

    public function destroyStatement(Request $request, Business $business, string $statement): JsonResponse
    {
        $this->authorise($request, $business);
        $s = BankStatement::query()->forBusiness($business)->where('ulid', $statement)->firstOrFail();
        $rec = Reconciliation::query()->where('statement_id', $s->id)->first();
        abort_if($rec?->status === 'completed', 422, 'This statement has a finished reconciliation and cannot be deleted. Reopen it first.');

        if ($rec) { // matching that was started but not finished is thrown away with it
            $this->service->cancel($business, $request->user(), $rec, $request->ip());
        }

        $s->delete();

        return response()->json(['message' => 'Statement deleted.']);
    }

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $rows = Reconciliation::query()->forBusiness($business)->orderByDesc('id')->limit(200)->get();

        // How far along each one is: lines dealt with (matched, added or ignored) out of all lines, in one query.
        $progress = DB::table('statement_lines')->whereIn('statement_id', $rows->pluck('statement_id'))
            ->selectRaw("statement_id, count(*) as total, sum(case when match_status in ('matched', 'created_entry', 'ignored') then 1 else 0 end) as handled, sum(case when match_status = 'suggested' then 1 else 0 end) as to_check")
            ->groupBy('statement_id')->get()->keyBy('statement_id');

        return response()->json(['data' => $rows->map(fn (Reconciliation $r): array => $this->reconciliation($r) + ['progress' => [
            'total' => (int) ($progress[$r->statement_id]->total ?? 0), 'handled' => (int) ($progress[$r->statement_id]->handled ?? 0), 'to_check' => (int) ($progress[$r->statement_id]->to_check ?? 0),
        ]])]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $data = $request->validate(['statement_id' => ['required', 'string', 'max:40']]);
        $statement = BankStatement::query()->forBusiness($business)->where('ulid', (string) $data['statement_id'])->firstOrFail();

        return response()->json(['data' => $this->reconciliation($this->service->start($business, $request->user(), $statement, $request->ip()))], 201);
    }

    /** The side-by-side view: statement lines with their matches, and the account's entries that are still free. */
    public function show(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $rec->status === 'completed' || $this->service->refresh($rec);
        $statement = BankStatement::query()->findOrFail($rec->statement_id);
        $account = MoneyAccount::query()->findOrFail($rec->money_account_id);
        $matches = ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->get()->groupBy('statement_line_id');
        $entries = Entry::query()->whereIn('id', $matches->flatten()->pluck('entry_id'))->get()->keyBy('id');

        $lines = StatementLine::query()->where('statement_id', $statement->id)->orderBy('posted_on')->orderBy('id')->get()->map(fn (StatementLine $l): array => $this->line($l, $account, $business) + [
            'matches' => $matches->get($l->id, collect())->filter(fn (ReconciliationMatch $m): bool => $entries->has($m->entry_id))->map(fn (ReconciliationMatch $m): array => [
                'id' => $m->id, 'entry' => $this->entry($entries[$m->entry_id], $account, $business), 'allocated' => $this->money($m->allocated_minor, $account),
                'method' => $m->method, 'confidence' => $m->confidence, 'status' => $m->status,
            ])->values(),
        ]);

        $from = CarbonImmutable::parse($statement->period_start->toDateString())->subDays(30)->startOfDay();
        $to = CarbonImmutable::parse($statement->period_end->toDateString())->addDays(30)->endOfDay();
        $free = Entry::query()->forBusiness($business)->where('account_id', $account->id)->whereNull('cleared_at')->whereBetween('entry_at', [$from, $to])->orderBy('entry_at')->orderBy('id')->limit(500)->get();

        return response()->json(['data' => $this->reconciliation($rec) + [
            'statement' => $this->statement($statement),
            'lines' => $lines,
            'unreconciled_entries' => $free->map(fn (Entry $e): array => $this->entry($e, $account, $business)),
            'comparison' => $this->comparison($business, $statement, $account, $this->freeCount($business, $statement, $account)),
            'variance' => $this->varianceOut($rec, $account),
        ]]);
    }

    /** For the upload form: how many entries each account has around the statement dates, so the right account is chosen. */
    public function coverage(Request $request, Business $business): JsonResponse
    {
        $this->authorise($request, $business);
        $q = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = CarbonImmutable::parse($q['from'])->subDays(10)->startOfDay()->utc()->toDateTimeString();
        $to = CarbonImmutable::parse($q['to'])->addDays(10)->endOfDay()->utc()->toDateTimeString();
        $counts = DB::table('entries')->where('business_id', $business->id)->whereNull('deleted_at')->whereNull('reconciliation_id')->whereBetween('entry_at', [$from, $to])
            ->groupBy('account_id')->selectRaw('account_id, count(*) as n')->pluck('n', 'account_id');

        return response()->json(['data' => MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->orderBy('id')->get()
            ->map(fn (MoneyAccount $a): array => ['id' => $a->ulid, 'name' => $a->name, 'currency' => $a->currency, 'entries' => (int) ($counts[$a->id] ?? 0)])->all()]);
    }

    /**
     * What this statement is being compared with, in words the screen can show: the account, the dates, how many
     * entries qualify and from which cashbooks, and where the entries are if they are not in this account.
     *
     * @return array<string, mixed>
     */
    private function comparison(Business $business, BankStatement $statement, MoneyAccount $account, int $free): array
    {
        $from = CarbonImmutable::parse($statement->period_start->toDateString())->subDays(10)->startOfDay();
        $to = CarbonImmutable::parse($statement->period_end->toDateString())->addDays(10)->endOfDay();
        $window = fn () => DB::table('entries')->where('entries.business_id', $business->id)->whereNull('entries.deleted_at')->whereNull('entries.reconciliation_id')
            ->whereBetween('entries.entry_at', [$from->utc()->toDateTimeString(), $to->utc()->toDateTimeString()]);

        $books = $window()->where('entries.account_id', $account->id)->join('books', 'books.id', '=', 'entries.book_id')
            ->groupBy('books.name')->selectRaw('books.name as name, count(*) as n')->orderByDesc('n')->get();
        $others = $window()->where('entries.account_id', '!=', $account->id)->join('money_accounts', 'money_accounts.id', '=', 'entries.account_id')
            ->where('money_accounts.currency', $account->currency)->whereNull('money_accounts.archived_at')
            ->groupBy('money_accounts.ulid', 'money_accounts.name')->selectRaw('money_accounts.ulid as id, money_accounts.name as name, count(*) as n')->orderByDesc('n')->get();

        return [
            'account' => $account->name, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'entries' => $free,
            'books' => $books->map(fn ($b): array => ['name' => $b->name, 'count' => (int) $b->n])->all(),
            'other_accounts' => $others->map(fn ($o): array => ['id' => $o->id, 'name' => $o->name, 'count' => (int) $o->n])->all(),
        ];
    }

    /**
     * Compare this statement with the entries of another account instead (for when the entries were recorded to
     * a different account than the one chosen at upload). Only before anything has been matched.
     */
    public function changeAccount(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $data = $request->validate(['account_id' => ['required', 'string', 'max:40']]);
        abort_if($rec->status === 'completed', 422, 'This statement is finished. Reopen it first.');
        abort_if(ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->exists(), 422, 'Matches have already been made. Cancel matching first, then choose the account.');
        $account = MoneyAccount::query()->forBusiness($business)->whereNull('archived_at')->where('ulid', (string) $data['account_id'])->firstOrFail();
        $statement = BankStatement::query()->findOrFail($rec->statement_id);
        abort_if($account->currency !== MoneyAccount::query()->findOrFail($rec->money_account_id)->currency, 422, 'Choose an account in the same currency as the statement.');

        DB::transaction(function () use ($rec, $statement, $account): void {
            $statement->forceFill(['money_account_id' => $account->id])->save();
            StatementLine::query()->where('statement_id', $statement->id)->update(['money_account_id' => $account->id]);
            $rec->forceFill(['money_account_id' => $account->id])->save();
        });

        return $this->show($request, $business, $reconciliation);
    }

    public function autoMatch(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $confirm = $request->validate(['auto_confirm' => ['sometimes', 'boolean']])['auto_confirm'] ?? false;

        return response()->json(['data' => $this->service->autoMatch($business, $rec, (bool) $confirm)]);
    }

    public function addMatch(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $data = $request->validate(['line_id' => ['required', 'string', 'max:40'], 'entry_id' => ['required', 'string', 'max:40'], 'amount' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $line = StatementLine::query()->forBusiness($business)->where('ulid', (string) $data['line_id'])->firstOrFail();
        $entry = Entry::query()->forBusiness($business)->where('ulid', (string) $data['entry_id'])->firstOrFail();
        $account = MoneyAccount::query()->findOrFail($rec->money_account_id);
        $minor = blank($data['amount'] ?? null) ? null : $this->parser->parse((string) $data['amount'], Currency::of($account->currency));
        $match = $this->service->addMatch($business, $request->user(), $rec, $line, $entry, $minor, $request->ip());

        return response()->json(['data' => ['id' => $match->id, 'status' => $match->status, 'allocated' => $this->money($match->allocated_minor, $account)]], 201);
    }

    public function confirmMatch(Request $request, Business $business, string $reconciliation, int $match): JsonResponse
    {
        return $this->setStatus($request, $business, $reconciliation, $match, 'confirmed');
    }

    public function rejectMatch(Request $request, Business $business, string $reconciliation, int $match): JsonResponse
    {
        return $this->setStatus($request, $business, $reconciliation, $match, 'rejected');
    }

    public function destroyMatch(Request $request, Business $business, string $reconciliation, int $match): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $this->service->deleteMatch($rec, ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->findOrFail($match));

        return response()->json(['message' => 'Match removed.']);
    }

    public function ignoreLine(Request $request, Business $business, string $reconciliation, string $line): JsonResponse
    {
        return $this->ignore($request, $business, $reconciliation, $line, true);
    }

    public function unignoreLine(Request $request, Business $business, string $reconciliation, string $line): JsonResponse
    {
        return $this->ignore($request, $business, $reconciliation, $line, false);
    }

    public function createEntry(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $data = $request->validate([
            'line_id' => ['required', 'string', 'max:40'], 'book_id' => ['required', 'string', 'max:40'],
            'category_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'contact_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'payment_mode_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'remarks' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $line = StatementLine::query()->forBusiness($business)->where('ulid', (string) $data['line_id'])->firstOrFail();
        $book = $this->book($request, $business, (string) $data['book_id']);
        $entry = $this->service->createEntryFromLine($business, $request->user(), $rec, $line, $book, $data, $request->ip());

        return response()->json(['data' => ['entry_id' => $entry->ulid]], 201);
    }

    public function variance(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $rec->status === 'completed' || $this->service->refresh($rec);

        return response()->json(['data' => $this->varianceOut($rec, MoneyAccount::query()->findOrFail($rec->money_account_id))]);
    }

    public function complete(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $data = $request->validate(['adjustment' => ['sometimes', 'array'], 'adjustment.book_id' => ['required_with:adjustment', 'string', 'max:40'], 'adjustment.category_id' => ['nullable', 'string', 'max:40'], 'adjustment.remarks' => ['nullable', 'string', 'max:1000']]);
        $adjustment = isset($data['adjustment']) ? ['book' => $this->book($request, $business, (string) $data['adjustment']['book_id']), 'category_id' => $data['adjustment']['category_id'] ?? null, 'remarks' => $data['adjustment']['remarks'] ?? null] : null;

        return response()->json(['data' => $this->reconciliation($this->service->complete($business, $request->user(), $rec, $adjustment, $request->ip()))]);
    }

    public function cancel(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $this->service->cancel($business, $request->user(), $rec, $request->ip());

        return response()->json(['message' => 'Matching cancelled. The statement is kept.']);
    }

    public function reopen(Request $request, Business $business, string $reconciliation): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);

        return response()->json(['data' => $this->reconciliation($this->service->reopen($business, $request->user(), $rec, $request->ip()))]);
    }

    private function setStatus(Request $request, Business $business, string $reconciliation, int $match, string $status): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $m = $this->service->setMatchStatus($rec, ReconciliationMatch::query()->where('reconciliation_id', $rec->id)->findOrFail($match), $status);

        return response()->json(['data' => ['id' => $m->id, 'status' => $m->status]]);
    }

    private function ignore(Request $request, Business $business, string $reconciliation, string $line, bool $ignored): JsonResponse
    {
        $rec = $this->find($request, $business, $reconciliation);
        $l = StatementLine::query()->forBusiness($business)->where('statement_id', $rec->statement_id)->where('ulid', $line)->firstOrFail();

        return response()->json(['data' => $this->line($this->service->setIgnored($rec, $l, $ignored), MoneyAccount::query()->findOrFail($rec->money_account_id))]);
    }

    /** Entries autoMatch can see: this account, not yet reconciled, within 10 days either side of the statement. */
    private function freeCount(Business $business, BankStatement $statement, MoneyAccount $account): int
    {
        $from = CarbonImmutable::parse($statement->period_start->toDateString())->subDays(10)->startOfDay();
        $to = CarbonImmutable::parse($statement->period_end->toDateString())->addDays(10)->endOfDay();

        return Entry::query()->forBusiness($business)->where('account_id', $account->id)->whereNull('reconciliation_id')->whereBetween('entry_at', [$from, $to])->count();
    }

    private function authorise(Request $request, Business $business): void
    {
        abort_unless($this->access->can($request->user(), $business, 'reconcile'), 403, 'You do not have permission to do that.');
    }

    private function find(Request $request, Business $business, string $ulid): Reconciliation
    {
        $this->authorise($request, $business);

        return Reconciliation::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function book(Request $request, Business $business, string $ulid): Book
    {
        $book = Book::query()->forBusiness($business)->where('ulid', $ulid)->first();
        abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);

        return $book;
    }

    /** @return array{minor: int, amount: string, currency: string} */
    private function money(int $minor, MoneyAccount $account): array
    {
        return ['minor' => $minor, 'amount' => (new Money($minor, Currency::of($account->currency)))->toDecimalString(), 'currency' => $account->currency];
    }

    /** @return array<string, mixed> */
    private function varianceOut(Reconciliation $rec, MoneyAccount $account): array
    {
        $v = $this->service->variance($rec);

        return [
            'statement_closing' => $this->money($v['statement_closing_minor'], $account), 'account_opening' => $this->money($v['opening_minor'], $account),
            'cleared' => $this->money($v['cleared_minor'], $account), 'cleared_balance' => $this->money($v['cleared_balance_minor'], $account),
            'variance' => $this->money($v['variance_minor'], $account), 'unresolved_lines' => $v['unresolved_lines'],
            'can_complete' => $v['unresolved_lines'] === 0 && $v['variance_minor'] === 0,
        ];
    }

    /** @return array<string, mixed> */
    private function statement(BankStatement $s): array
    {
        $account = MoneyAccount::query()->findOrFail($s->money_account_id);

        return [
            'id' => $s->ulid, 'account_id' => $account->ulid, 'account' => $account->name, 'period_start' => $s->period_start->toDateString(), 'period_end' => $s->period_end->toDateString(),
            'opening_balance' => $this->money($s->opening_balance_minor, $account), 'closing_balance' => $this->money($s->closing_balance_minor, $account),
            'source' => $s->source, 'status' => $s->status, 'lines_count' => StatementLine::query()->where('statement_id', $s->id)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function reconciliation(Reconciliation $r): array
    {
        return [
            'id' => $r->ulid, 'statement_id' => BankStatement::query()->whereKey($r->statement_id)->value('ulid'), 'account_id' => MoneyAccount::query()->whereKey($r->money_account_id)->value('ulid'),
            'status' => $r->status, 'completed_at' => $r->completed_at, 'variance_minor' => $r->variance_minor,
        ];
    }

    /** @return array<string, mixed> */
    private function line(StatementLine $l, MoneyAccount $account, ?Business $business = null): array
    {
        $out = ['id' => $l->ulid, 'date' => $l->posted_on->toDateString(), 'description' => $l->description, 'reference' => $l->reference, 'amount' => $this->money($l->amount_minor, $account), 'status' => $l->match_status];

        // Matcher stage 3: when nothing matched, the entry rules say how a new entry for this line would be filled in.
        if ($l->match_status === 'unmatched' && $business !== null) {
            $suggestion = app(RuleEngine::class)->suggest($business, null, $l->description, $l->amount_minor, $account);
            $suggestion === null || $out['rule_suggestion'] = $suggestion;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function entry(Entry $e, MoneyAccount $account, Business $business): array
    {
        $signed = $e->type === EntryType::CashIn ? $e->amount_minor : -$e->amount_minor;

        return ['id' => $e->ulid, 'date' => $e->entry_at->setTimezone($business->timezone)->toDateString(), 'amount' => $this->money($signed, $account), 'remarks' => $e->remarks, 'cleared' => $e->cleared_at !== null, 'reconciled' => $e->reconciliation_id !== null];
    }
}
