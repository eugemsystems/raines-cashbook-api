<?php

namespace App\Http\Controllers\Api\V1\Admin\Coach;

use App\Http\Controllers\Controller;
use App\Models\AiKey;
use App\Services\Ai\AiKeyPool;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin > AI > API keys: several keys per provider, so questions are spread across them and a key that reaches its
 * free limit rests while the others answer. Keys are stored encrypted and never sent back: only their last 4 characters.
 */
class AiKeysAdminController extends Controller
{
    public function __construct(private readonly AiKeyPool $pool, private readonly AuditLogService $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->pool->status(), 'meta' => ['providers' => AiKeyPool::PROVIDERS]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(AiKeyPool::PROVIDERS))],
            'label' => ['nullable', 'string', 'max:80'],
            'key' => ['required', 'string', 'min:10', 'max:500', 'regex:/^\S+$/'],
        ], ['key.regex' => 'Paste one key, without spaces.']);

        $exists = AiKey::query()->where('provider', $data['provider'])->get()->contains(fn (AiKey $k): bool => $k->secret === $data['key']);
        abort_if($exists, 422, 'This key is already in the list.');

        $count = AiKey::query()->where('provider', $data['provider'])->count();
        $key = AiKey::query()->create([
            'provider' => $data['provider'], 'secret' => $data['key'], 'created_by' => $request->user()?->id,
            'label' => filled($data['label'] ?? null) ? $data['label'] : $this->pool->name($data['provider']).' key '.($count + 1),
        ]);
        $this->audit->record('ai.key.added', $request->user(), $key, ['provider' => $key->provider, 'label' => $key->label, 'ending' => substr($key->secret, -4)], $request->ip());

        return response()->json(['data' => $this->row($key)], 201);
    }

    public function update(Request $request, AiKey $aiKey): JsonResponse
    {
        $data = $request->validate(['label' => ['sometimes', 'string', 'max:80'], 'is_active' => ['sometimes', 'boolean'], 'retry' => ['sometimes', 'boolean']]);
        $aiKey->fill(collect($data)->only(['label', 'is_active'])->all());

        if ($data['retry'] ?? false) {
            $aiKey->forceFill(['rest_until' => null, 'last_error' => null]); // try it again now
        }

        if ($aiKey->isDirty()) {
            $changed = array_keys($aiKey->getDirty());
            $aiKey->save();
            $this->audit->record('ai.key.updated', $request->user(), $aiKey, ['label' => $aiKey->label, 'changed' => $changed], $request->ip());
        }

        return response()->json(['data' => $this->row($aiKey)]);
    }

    public function destroy(Request $request, AiKey $aiKey): JsonResponse
    {
        $this->audit->record('ai.key.deleted', $request->user(), $aiKey, ['provider' => $aiKey->provider, 'label' => $aiKey->label, 'ending' => substr($aiKey->secret, -4)], $request->ip());
        $aiKey->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function row(AiKey $key): array
    {
        return collect($this->pool->status())->firstWhere('id', $key->ulid) ?? [
            'id' => $key->ulid, 'provider' => $key->provider, 'label' => $key->label, 'ending' => substr($key->secret, -4), 'is_active' => $key->is_active,
            'rest_until' => null, 'last_error' => null, 'uses_today' => $key->usesToday(), 'last_used_at' => null, 'from_settings' => false,
        ];
    }
}
