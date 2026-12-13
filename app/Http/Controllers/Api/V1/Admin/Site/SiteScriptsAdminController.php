<?php

namespace App\Http\Controllers\Api\V1\Admin\Site;

use App\Http\Controllers\Controller;
use App\Models\SiteScript;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin's Website Scripts screen: code such as a chat widget, pasted once and added to the website's pages
 * without rebuilding it. The code runs in every visitor's browser, so every change is recorded in the audit log.
 */
class SiteScriptsAdminController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SiteScript::query()->with('editor:id,name')->orderBy('sort')->orderBy('id')->get()->map(fn (SiteScript $s) => $this->present($s))->values(),
            'meta' => ['placements' => SiteScript::PLACEMENTS, 'pages' => SiteScript::PAGES],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $script = new SiteScript($this->validated($request, true));
        $script->updated_by = $request->user()?->id;
        $script->save();
        $this->audit->record('site.script.created', $request->user(), $script, $this->trail($script), $request->ip());

        return response()->json(['data' => $this->present($script->load('editor:id,name'))], 201);
    }

    public function update(Request $request, SiteScript $siteScript): JsonResponse
    {
        $siteScript->fill($this->validated($request, false));
        if ($siteScript->isDirty()) {
            $siteScript->updated_by = $request->user()?->id;
            $changed = array_keys($siteScript->getDirty());
            $siteScript->save();
            $this->audit->record('site.script.updated', $request->user(), $siteScript, $this->trail($siteScript) + ['changed' => $changed], $request->ip());
        }

        return response()->json(['data' => $this->present($siteScript->load('editor:id,name'))]);
    }

    public function destroy(Request $request, SiteScript $siteScript): JsonResponse
    {
        $this->audit->record('site.script.deleted', $request->user(), $siteScript, $this->trail($siteScript), $request->ip());
        $siteScript->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$required, 'string', 'max:120'],
            'code' => [$required, 'string', 'max:20000'],
            'placement' => ['sometimes', Rule::in(array_keys(SiteScript::PLACEMENTS))],
            'pages' => ['sometimes', Rule::in(array_keys(SiteScript::PAGES))],
            'needs_consent' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);
    }

    /** What the audit log keeps: enough to see what ran on the site, including a fingerprint of the code. */
    private function trail(SiteScript $s): array
    {
        return ['name' => $s->name, 'pages' => $s->pages, 'placement' => $s->placement, 'enabled' => $s->is_enabled, 'needs_consent' => $s->needs_consent, 'code_sha1' => sha1($s->code)];
    }

    /** @return array<string, mixed> */
    private function present(SiteScript $s): array
    {
        return [
            'id' => $s->ulid, 'name' => $s->name, 'code' => $s->code, 'placement' => $s->placement, 'pages' => $s->pages,
            'needs_consent' => $s->needs_consent, 'is_enabled' => $s->is_enabled, 'sort' => $s->sort,
            'updated_at' => $s->updated_at?->toIso8601String(), 'updated_by' => $s->editor?->name,
        ];
    }
}
