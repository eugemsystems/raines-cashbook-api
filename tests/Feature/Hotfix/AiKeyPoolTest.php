<?php

use App\Models\AiKey;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Ai\AiKeyPool;
use App\Services\Ai\AiKeysBusy;
use App\Services\Paste\FreeAiReader;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function akGemini(string $text = '{"rows":[]}'): array
{
    return ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
}

function akSend(): string
{
    return (string) app(AiKeyPool::class)->send('gemini', fn (string $key) => Http::withHeaders(['x-goog-api-key' => $key])->post('https://generativelanguage.googleapis.com/v1beta/models/m:generateContent', []))
        ->json('candidates.0.content.parts.0.text');
}

it('spreads questions across the keys, least used first', function () {
    config(['services.gemini.api_key' => 'settings-key-1,settings-key-2']);
    AiKey::query()->create(['provider' => 'gemini', 'label' => 'Project 3', 'secret' => 'table-key-3']);
    $used = [];
    Http::fake(function (Request $r) use (&$used) {
        $used[] = $r->header('x-goog-api-key')[0];

        return Http::response(akGemini());
    });

    foreach (range(1, 6) as $i) {
        akSend();
    }

    expect(array_count_values($used))->toBe(['table-key-3' => 2, 'settings-key-1' => 2, 'settings-key-2' => 2])
        ->and(AiKey::query()->first()->uses_today)->toBe(2);
});

it('rests a key that reaches its limit and answers with the next one', function () {
    config(['services.gemini.api_key' => '']);
    $first = AiKey::query()->create(['provider' => 'gemini', 'label' => 'One', 'secret' => 'key-one-xxxx']);
    AiKey::query()->create(['provider' => 'gemini', 'label' => 'Two', 'secret' => 'key-two-xxxx']);
    $asked = [];
    Http::fake(function (Request $r) use (&$asked) {
        $asked[] = $key = $r->header('x-goog-api-key')[0];

        return $key === 'key-one-xxxx'
            ? Http::response(['error' => ['code' => 429, 'details' => [['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]]]]], 429)
            : Http::response(akGemini('from two'));
    });

    expect(akSend())->toBe('from two')->and($asked)->toBe(['key-one-xxxx', 'key-two-xxxx']);
    $first->refresh();
    expect($first->rest_until->isFuture())->toBeTrue()->and($first->last_error)->toBe('Reached its limit');

    // While it rests, key one is not even asked.
    $asked = [];
    expect(akSend())->toBe('from two')->and($asked)->toBe(['key-two-xxxx']);
});

it('says so plainly when every key has reached its limit, and skips a refused key', function () {
    config(['services.gemini.api_key' => 'only-key-xxxx', 'services.gemini.model' => 'm']);
    Http::fake(fn (Request $r) => match ($r->header('x-goog-api-key')[0]) {
        'bad-key-xxxx' => Http::response([], 403),
        'good-key-xxxx' => Http::response(akGemini('good')),
        default => Http::response(['error' => ['code' => 429]], 429, ['Retry-After' => '120']),
    });

    expect(fn () => akSend())->toThrow(AiKeysBusy::class, 'All AI keys have reached their limit');
    expect(fn () => app(FreeAiReader::class)->read('Sales 10'))->toThrow(RuntimeException::class, 'All AI keys have reached their limit');

    AiKey::query()->create(['provider' => 'gemini', 'label' => 'Bad', 'secret' => 'bad-key-xxxx']);
    AiKey::query()->create(['provider' => 'gemini', 'label' => 'Good', 'secret' => 'good-key-xxxx']);
    expect(akSend())->toBe('good');
    expect(AiKey::query()->where('label', 'Bad')->value('last_error'))->toContain('403');
});

it('lets staff add, pause, retry and delete keys, and never shows a key back', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $as = fn () => $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->unix()]);
    config(['services.gemini.api_key' => 'from-env-abcd']);

    $id = $as()->postJson('/api/v1/admin/ai-keys', ['provider' => 'gemini', 'key' => 'AIzaSecretValue1234'], ['Referer' => 'http://localhost'])
        ->assertCreated()->assertJsonPath('data.ending', '1234')->assertJsonPath('data.label', 'Google Gemini key 1')->json('data.id');
    $as()->postJson('/api/v1/admin/ai-keys', ['provider' => 'gemini', 'key' => 'AIzaSecretValue1234'], ['Referer' => 'http://localhost'])->assertUnprocessable();
    $as()->postJson('/api/v1/admin/ai-keys', ['provider' => 'openai', 'key' => 'whatever-123456'], ['Referer' => 'http://localhost'])->assertUnprocessable();

    $list = $as()->getJson('/api/v1/admin/ai-keys')->assertOk();
    expect($list->getContent())->not->toContain('AIzaSecretValue1234')->not->toContain('from-env-abcd')
        ->and(collect($list->json('data'))->pluck('from_settings')->all())->toBe([false, true]);
    expect(AiKey::query()->first()->getRawOriginal('secret'))->not->toContain('AIzaSecretValue1234'); // encrypted at rest

    AiKey::query()->first()->update(['rest_until' => now()->addHour(), 'last_error' => 'Reached its limit']);
    $as()->patchJson("/api/v1/admin/ai-keys/{$id}", ['retry' => true, 'is_active' => false])->assertOk()->assertJsonPath('data.rest_until', null)->assertJsonPath('data.is_active', false);
    $as()->deleteJson("/api/v1/admin/ai-keys/{$id}")->assertNoContent();

    expect(AuditLog::query()->where('event', 'like', 'ai.key.%')->orderBy('id')->pluck('event')->all())->toBe(['ai.key.added', 'ai.key.updated', 'ai.key.deleted']);

    $customer = User::factory()->create();
    $this->actingAs($customer)->getJson('/api/v1/admin/ai-keys')->assertForbidden();
});

it('keeps one chat turn on the same key, and moves on only when that key fails', function () {
    foreach (['One', 'Two', 'Three'] as $label) {
        AiKey::query()->create(['provider' => 'gemini', 'label' => $label, 'secret' => 'key-'.strtolower($label), 'is_active' => true]);
    }

    $seen = [];
    $pool = app(AiKeyPool::class);
    $send = function () use ($pool, &$seen) {
        return $pool->send('gemini', function (string $key) use (&$seen) {
            $seen[] = $key;

            return Http::fake(['*' => Http::response(['ok' => true])])->get('https://example.test');
        });
    };

    $pool->beginTurn();
    $send();
    $send();
    $send();
    $pool->endTurn();

    expect(array_unique($seen))->toHaveCount(1);

    $pool->send('gemini', fn (string $key) => Http::fake(['*' => Http::response(['ok' => true])])->get('https://example.test')); // the next question
    expect(app(AiKeyPool::class))->toBe($pool);
});
