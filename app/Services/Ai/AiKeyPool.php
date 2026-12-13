<?php

namespace App\Services\Ai;

use App\Models\AiKey;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * All the API keys for one AI provider: the keys added under Admin > AI, plus the one(s) in AI settings or .env
 * (several may be given there, separated by commas). Each question goes to the key used least today. When the
 * provider says a key reached its limit (429), or refuses it (401/403), that key rests and the next one is tried
 * straight away, so the person asking does not notice.
 *
 * Free-tier limits are usually counted per project or account, not per key: keys only add capacity when they
 * come from different projects or accounts.
 */
class AiKeyPool
{
    public const PROVIDERS = ['gemini' => 'Google Gemini', 'anthropic' => 'Anthropic', 'groq' => 'Groq'];

    private const SETTINGS = ['gemini' => 'services.gemini.api_key', 'anthropic' => 'services.anthropic.api_key', 'groq' => 'services.groq.api_key'];

    /** @var array<string, string>|null provider => the key this turn is using; null outside a turn */
    private ?array $turn = null;

    /**
     * Starts one piece of work (a chat question) that may make several requests. They all use the same key,
     * and only move to another when it reaches its limit or fails.
     */
    public function beginTurn(): void
    {
        $this->turn = [];
    }

    public function endTurn(): void
    {
        $this->turn = null;
    }

    /** Whether the provider has any key at all, resting or not. */
    public function has(string $provider): bool
    {
        return $this->all($provider) !== [];
    }

    /**
     * Sends the request with one key after another until one is answered.
     *
     * @param  Closure(string): Response  $request  builds and sends the request with the given key
     *
     * @throws AiKeysBusy when every key is resting
     * @throws ConnectionException when no key could reach the provider
     */
    public function send(string $provider, Closure $request): Response
    {
        $keys = $this->ready($provider);

        if ($keys === []) {
            throw new AiKeysBusy($this->has($provider)
                ? 'All AI keys have reached their limit for now. Please try again in a little while.'
                : 'AI is not set up yet. Please try again later.');
        }

        $last = null;

        foreach ($keys as $key) {
            try {
                $response = $request($key['secret']);
            } catch (ConnectionException $e) {
                $last = $e;

                continue;
            }

            if ($response->successful()) {
                $this->used($key);

                if ($this->turn !== null) {
                    $this->turn[$provider] = $key['secret'];
                }

                return $response;
            }

            $status = $response->status();

            if ($status === 429) {
                $this->rest($key, $this->restSeconds($response), 'Reached its limit');
            } elseif (in_array($status, [401, 403], true)) {
                $this->rest($key, 3600, "Refused by {$this->name($provider)} ({$status}). Check the key.");
            } elseif ($status < 500) {
                return $response; // a problem with the request itself: another key would get the same answer
            }

            $last = $response;
        }

        if ($last instanceof Response && $last->status() === 429) {
            throw new AiKeysBusy('All AI keys have reached their limit for now. Please try again in a little while.');
        }

        return $last instanceof Response ? $last : throw $last;
    }

    /**
     * Every key with how it is doing, for the admin screen. Keys from AI settings or .env come last.
     *
     * @return list<array{id: string|null, provider: string, label: string, ending: string, is_active: bool, rest_until: string|null, last_error: string|null, uses_today: int, last_used_at: string|null, from_settings: bool}>
     */
    public function status(): array
    {
        $rows = [];

        foreach (array_keys(self::PROVIDERS) as $provider) {
            foreach ($this->all($provider, false) as $k) {
                $rows[] = [
                    'id' => $k['ulid'], 'provider' => $provider, 'label' => $k['label'], 'ending' => substr($k['secret'], -4), 'is_active' => $k['active'],
                    'rest_until' => $k['rest'] !== null && $k['rest'] > time() ? Carbon::createFromTimestamp($k['rest'])->toIso8601String() : null,
                    'last_error' => $k['error'], 'uses_today' => $k['uses'], 'last_used_at' => $k['last'] > 0 ? Carbon::createFromTimestamp($k['last'])->toIso8601String() : null,
                    'from_settings' => $k['id'] === null,
                ];
            }
        }

        return $rows;
    }

    public function name(string $provider): string
    {
        return self::PROVIDERS[$provider] ?? $provider;
    }

    /** Keys not resting, least used today first. @return list<array<string, mixed>> */
    private function ready(string $provider): array
    {
        $keys = array_values(array_filter($this->all($provider), fn (array $k): bool => $k['rest'] === null || $k['rest'] <= time()));
        usort($keys, fn (array $a, array $b): int => [$a['uses'], $a['last']] <=> [$b['uses'], $b['last']]);

        $mine = $this->turn[$provider] ?? null;

        if ($mine !== null) { // keep this turn on the key that already answered it, while it is still ready
            usort($keys, fn (array $a, array $b): int => ($b['secret'] === $mine) <=> ($a['secret'] === $mine));
        }

        return $keys;
    }

    /** @return list<array{id: int|null, ulid: string|null, label: string, secret: string, active: bool, rest: int|null, error: string|null, uses: int, last: int}> */
    private function all(string $provider, bool $activeOnly = true): array
    {
        $keys = [];

        try {
            $rows = AiKey::query()->where('provider', $provider)->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
        } catch (QueryException) {
            $rows = collect(); // before the migration has run
        }

        foreach ($rows as $row) {
            $keys[$row->secret] = [
                'id' => $row->id, 'ulid' => $row->ulid, 'label' => $row->label, 'secret' => $row->secret, 'active' => $row->is_active,
                'rest' => $row->rest_until?->getTimestamp(), 'error' => $row->last_error, 'uses' => $row->usesToday(), 'last' => (int) $row->last_used_at?->getTimestamp(),
            ];
        }

        $configured = (string) config(self::SETTINGS[$provider] ?? '');
        $n = 0;

        foreach (preg_split('/[\s,;]+/', $configured, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $secret) {
            if (isset($keys[$secret])) {
                continue;
            }

            $state = (array) Cache::get($this->cacheKey($secret), []);
            $keys[$secret] = [
                'id' => null, 'ulid' => null, 'label' => 'From AI settings'.(++$n > 1 ? " ({$n})" : ''), 'secret' => $secret, 'active' => true,
                'rest' => $state['rest'] ?? null, 'error' => $state['error'] ?? null,
                'uses' => ($state['day'] ?? null) === today()->toDateString() ? (int) ($state['uses'] ?? 0) : 0, 'last' => (int) ($state['last'] ?? 0),
            ];
        }

        return array_values($keys);
    }

    /** @param  array<string, mixed>  $key */
    private function used(array $key): void
    {
        if ($key['id'] !== null) {
            $row = AiKey::query()->find($key['id']);
            $row?->forceFill([
                'uses_today' => $row->usesToday() + 1, 'uses_on' => today(), 'last_used_at' => now(), 'rest_until' => null, 'last_error' => null,
            ])->save();

            return;
        }

        $this->remember($key['secret'], fn (array $s): array => [
            'day' => today()->toDateString(), 'uses' => (($s['day'] ?? null) === today()->toDateString() ? (int) ($s['uses'] ?? 0) : 0) + 1,
            'last' => time(), 'rest' => null, 'error' => null,
        ]);
    }

    /** @param  array<string, mixed>  $key */
    private function rest(array $key, int $seconds, string $error): void
    {
        $until = now()->addSeconds(max(30, min($seconds, 86400)));

        if ($key['id'] !== null) {
            AiKey::query()->whereKey($key['id'])->update(['rest_until' => $until, 'last_error' => $error]);

            return;
        }

        $this->remember($key['secret'], fn (array $s): array => ['rest' => $until->getTimestamp(), 'error' => $error] + $s);
    }

    /** How long a key that reached its limit should rest: as the provider says, or until its daily quota resets. */
    private function restSeconds(Response $response): int
    {
        $after = $response->header('Retry-After');

        if (is_numeric($after)) {
            return (int) $after;
        }

        $body = json_encode($response->json()) ?: '';

        // Gemini's free daily quota resets at midnight, Pacific time.
        if (preg_match('/PerDay/i', $body)) {
            return (int) now()->diffInSeconds(now('America/Los_Angeles')->addDay()->startOfDay(), true);
        }

        if (preg_match('/"retryDelay":"(\d+)(?:\.\d+)?s"/', $body, $m)) {
            return (int) $m[1];
        }

        return 60;
    }

    /** @param  Closure(array<string, mixed>): array<string, mixed>  $change */
    private function remember(string $secret, Closure $change): void
    {
        $key = $this->cacheKey($secret);
        Cache::put($key, $change((array) Cache::get($key, [])), now()->addDays(2));
    }

    private function cacheKey(string $secret): string
    {
        return 'ai-key:'.sha1($secret);
    }
}
