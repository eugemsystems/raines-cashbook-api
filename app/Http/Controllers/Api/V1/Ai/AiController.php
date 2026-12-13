<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\Business;
use App\Models\EntryRule;
use App\Models\EntrySuggestion;
use App\Models\Reconciliation;
use App\Models\StatementLine;
use App\Services\Ai\AiGateway;
use App\Services\Ai\CategorySuggester;
use App\Services\Ai\MatchAssist;
use App\Services\Ai\ReceiptExtractor;
use App\Services\Businesses\BusinessAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** AI assistance (docs §21.6). Suggestions only: nothing here writes to the ledger. Needs the plan feature `ai_assist` and a monthly quota. */
class AiController extends Controller
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly CategorySuggester $categories,
        private readonly ReceiptExtractor $receipts,
        private readonly MatchAssist $matches,
        private readonly AiGateway $gateway,
    ) {}

    public function suggestCategory(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.(int) config('ai.max_batch', 25)],
            'items.*.description' => ['required', 'string', 'max:1000'],
            'items.*.type' => ['required', Rule::in(['in', 'out'])],
            'items.*.amount_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'items.*.contact_id' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        return response()->json(['data' => $this->categories->suggest($business, $request->user(), array_values($data['items']))]);
    }

    public function extractReceipt(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $request->validate(['file' => ['required', 'file', 'max:5120']]);

        return response()->json(['data' => $this->receipts->extract($business, $request->user(), $request->file('file'))], 201);
    }

    public function matchAssist(Request $request, Business $business, string $reconciliation, string $line): JsonResponse
    {
        $this->can($request, $business, 'reconcile');
        $rec = Reconciliation::query()->forBusiness($business)->where('ulid', $reconciliation)->firstOrFail();
        $l = StatementLine::query()->forBusiness($business)->where('statement_id', $rec->statement_id)->where('ulid', $line)->firstOrFail();
        abort_unless(in_array($l->match_status, ['unmatched', 'suggested'], true), 422, 'That line is already handled.');

        return response()->json(['data' => $this->matches->rank($business, $request->user(), $rec, $l)]);
    }

    /** Accept / reject / edit. Repeated accepts of the same description and category come back with a ready-made rule proposal. */
    public function feedback(Request $request, Business $business, string $suggestion): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'rejected', 'edited'])], 'category_id' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $row = EntrySuggestion::query()->forBusiness($business)->where('ulid', $suggestion)->firstOrFail();
        $row->update(['status' => $data['status'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        $proposal = null;
        $chosen = $data['status'] === 'accepted' ? ($row->suggestion['category_id'] ?? null) : ($data['status'] === 'edited' ? ($data['category_id'] ?? null) : null);

        if ($row->kind === 'category' && $chosen !== null && in_array($data['status'], ['accepted', 'edited'], true) && $row->input !== null && trim($row->input) !== '') {
            $same = EntrySuggestion::query()->forBusiness($business)->where('kind', 'category')->where('input_hash', $row->input_hash)->whereIn('status', ['accepted', 'edited'])->get()
                ->filter(fn (EntrySuggestion $s): bool => ($s->status === 'accepted' ? ($s->suggestion['category_id'] ?? null) : null) === $chosen || $s->id === $row->id)->count();

            if ($same >= CategorySuggester::acceptedTimesNeeded() && ! $this->ruleExists($business, $row->input, $chosen)) {
                $proposal = ['name' => mb_substr('Auto: '.$row->input, 0, 120), 'conditions' => [['field' => 'remarks', 'op' => 'equals', 'value' => $row->input]], 'actions' => [['type' => 'set_category', 'value' => $chosen]], 'apply_on' => ['create', 'import', 'statement']];
            }
        }

        return response()->json(['data' => ['id' => $row->ulid, 'status' => $row->status, 'rule_proposal' => $proposal]]);
    }

    public function usage(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'totals.view');
        $month = AiUsage::query()->forBusiness($business)->where('created_at', '>=', now()->startOfMonth());

        return response()->json(['data' => [
            'enabled' => true,
            'suggestions' => ['used' => $this->gateway->usedThisMonth($business, 'category'), 'limit' => null],
            'extractions' => ['used' => $this->gateway->usedThisMonth($business, 'receipt'), 'limit' => null],
            'cached_answers' => (clone $month)->where('cached', true)->count(),
            'acceptance' => $this->acceptance($business),
        ]]);
    }

    /** @return array<string, int|float|null> */
    private function acceptance(Business $business): array
    {
        $decided = EntrySuggestion::query()->forBusiness($business)->where('kind', 'category')->where('status', '!=', 'pending')->count();
        $accepted = EntrySuggestion::query()->forBusiness($business)->where('kind', 'category')->where('status', 'accepted')->count();

        return ['decided' => $decided, 'accepted' => $accepted, 'rate' => $decided === 0 ? null : round($accepted / $decided, 3)];
    }

    private function ruleExists(Business $business, string $text, string $category): bool
    {
        return EntryRule::query()->forBusiness($business)->get()->contains(fn (EntryRule $r): bool => collect($r->conditions)->contains(fn (array $c): bool => $c['field'] === 'remarks' && mb_strtolower((string) $c['value']) === mb_strtolower($text))
            && collect($r->actions)->contains(fn (array $a): bool => $a['type'] === 'set_category' && $a['value'] === $category));
    }

    private function can(Request $request, Business $business, string $capability): void
    {
        abort_unless($this->access->can($request->user(), $business, $capability), 403, 'You do not have permission to do that.');
    }
}
