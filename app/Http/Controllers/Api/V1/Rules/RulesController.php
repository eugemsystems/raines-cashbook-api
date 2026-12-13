<?php

namespace App\Http\Controllers\Api\V1\Rules;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\EntryRule;
use App\Models\RuleRun;
use App\Services\AuditLogService;
use App\Services\Rules\RuleEngine;
use App\Services\Rules\RuleRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Entry rules. Needs the `rules.manage` capability (owner, admin) and the plan feature `rules`. */
class RulesController extends Controller
{
    public function __construct(
        private readonly RuleEngine $engine,
        private readonly RuleRunService $runs,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Business $business): JsonResponse
    {
        return response()->json(['data' => EntryRule::query()->forBusiness($business)->orderBy('priority')->orderBy('id')->get()->map(fn (EntryRule $r): array => $this->present($r, $business))]);
    }

    public function show(Business $business, string $rule): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($business, $rule), $business)]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $this->validated($request, $business);

        $rule = EntryRule::create([
            'business_id' => $business->id, 'created_by' => $request->user()->id, 'book_id' => $this->bookId($business, $data['book_id'] ?? null),
            'name' => $data['name'], 'priority' => $data['priority'] ?? 100, 'enabled' => $data['enabled'] ?? true, 'stop_on_match' => $data['stop_on_match'] ?? true,
            'conditions' => $data['conditions'], 'actions' => $data['actions'], 'apply_on' => $data['apply_on'] ?? ['create', 'import', 'statement'],
        ]);
        $this->engine->flush($business->id);
        $this->audit->record('rule.created', $request->user(), $business, ['rule' => $rule->ulid], $request->ip());

        return response()->json(['data' => $this->present($rule, $business)], 201);
    }

    public function update(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($business, $rule);
        $data = $this->validated($request, $business, true);

        $fill = array_intersect_key($data, array_flip(['name', 'priority', 'enabled', 'stop_on_match', 'conditions', 'actions', 'apply_on']));
        array_key_exists('book_id', $data) && $fill['book_id'] = $this->bookId($business, $data['book_id']);
        $model->update($fill);
        $this->engine->flush($business->id);
        $this->audit->record('rule.updated', $request->user(), $business, ['rule' => $model->ulid], $request->ip());

        return response()->json(['data' => $this->present($model->refresh(), $business)]);
    }

    public function destroy(Request $request, Business $business, string $rule): JsonResponse
    {
        $model = $this->find($business, $rule);
        $model->delete();
        $this->engine->flush($business->id);
        $this->audit->record('rule.deleted', $request->user(), $business, ['rule' => $model->ulid], $request->ip());

        return response()->json(null, 204);
    }

    public function preview(Request $request, Business $business, string $rule): JsonResponse
    {
        $data = $request->validate(['overwrite' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->runs->preview($business, $this->find($business, $rule), (bool) ($data['overwrite'] ?? false))]);
    }

    public function run(Request $request, Business $business, string $rule): JsonResponse
    {
        $data = $request->validate(['overwrite' => ['sometimes', 'boolean']]);
        $run = $this->runs->apply($business, $request->user(), $this->find($business, $rule), (bool) ($data['overwrite'] ?? false), $request->ip());
        $this->audit->record('rule.run', $request->user(), $business, ['rule' => $rule, 'run' => $run->ulid, 'changed' => $run->changed_count], $request->ip());

        return response()->json(['data' => $this->presentRun($run)], 201);
    }

    public function runs(Business $business): JsonResponse
    {
        return response()->json(['data' => RuleRun::query()->forBusiness($business)->orderByDesc('id')->limit(50)->get()->map(fn (RuleRun $r): array => $this->presentRun($r))]);
    }

    public function undo(Request $request, Business $business, string $run): JsonResponse
    {
        $model = RuleRun::query()->forBusiness($business)->where('ulid', $run)->firstOrFail();

        return response()->json(['data' => $this->presentRun($this->runs->undo($business, $request->user(), $model, $request->ip()))]);
    }

    private function find(Business $business, string $ulid): EntryRule
    {
        return EntryRule::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function bookId(Business $business, mixed $ulid): ?int
    {
        return $ulid === null ? null : (Book::query()->forBusiness($business)->where('ulid', (string) $ulid)->value('id') ?? throw ValidationException::withMessages(['book_id' => 'Unknown book.']));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Business $business, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'book_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'priority' => ['sometimes', 'integer', 'between:1,9999'],
            'enabled' => ['sometimes', 'boolean'],
            'stop_on_match' => ['sometimes', 'boolean'],
            'apply_on' => ['sometimes', 'array', 'min:1'],
            'apply_on.*' => ['string', Rule::in(RuleEngine::TRIGGERS)],
            'conditions' => [$req, 'array', 'min:1', 'max:10'],
            'conditions.*.field' => ['required', 'string', Rule::in(array_keys(RuleEngine::FIELDS))],
            'conditions.*.op' => ['required', 'string'],
            'conditions.*.value' => ['required'],
            'actions' => [$req, 'array', 'min:1', 'max:10'],
            'actions.*.type' => ['required', 'string', Rule::in(RuleEngine::ACTIONS)],
            'actions.*.value' => ['required', 'string', 'max:40'],
        ]);

        foreach ($data['conditions'] ?? [] as $i => $c) {
            in_array($c['op'], RuleEngine::FIELDS[$c['field']], true) || throw ValidationException::withMessages(["conditions.$i.op" => 'That operator does not apply to this field.']);

            if ($c['field'] === 'amount' && $c['op'] === 'between') {
                is_array($c['value']) && (isset($c['value']['min']) || isset($c['value']['max'])) || throw ValidationException::withMessages(["conditions.$i.value" => 'Give a min and/or max amount in minor units.']);
            } elseif ($c['field'] === 'amount' && ! is_numeric($c['value'])) {
                throw ValidationException::withMessages(["conditions.$i.value" => 'Give the amount in minor units.']);
            } elseif ($c['field'] === 'type' && ! in_array($c['value'], ['in', 'out'], true)) {
                throw ValidationException::withMessages(["conditions.$i.value" => 'Use in or out.']);
            } elseif ($c['field'] === 'remarks' && (! is_string($c['value']) || trim($c['value']) === '')) {
                throw ValidationException::withMessages(["conditions.$i.value" => 'Enter the text to look for.']);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(EntryRule $r, Business $business): array
    {
        return [
            'id' => $r->ulid, 'name' => $r->name, 'book_id' => $r->book_id === null ? null : Book::query()->forBusiness($business)->whereKey($r->book_id)->value('ulid'),
            'priority' => $r->priority, 'enabled' => $r->enabled, 'stop_on_match' => $r->stop_on_match, 'apply_on' => $r->apply_on,
            'conditions' => $r->conditions, 'actions' => $r->actions, 'match_count' => $r->match_count, 'last_matched_at' => $r->last_matched_at,
        ];
    }

    /** @return array<string, mixed> */
    private function presentRun(RuleRun $r): array
    {
        return ['id' => $r->ulid, 'rule_id' => $r->rule_id === null ? null : EntryRule::query()->whereKey($r->rule_id)->value('ulid'), 'status' => $r->status, 'changed_count' => $r->changed_count, 'created_at' => $r->created_at, 'undone_at' => $r->undone_at];
    }
}
