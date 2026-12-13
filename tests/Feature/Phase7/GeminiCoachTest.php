<?php

use App\Exceptions\BusinessRuleException;
use App\Services\Coach\AnthropicCoachModel;
use App\Services\Coach\CoachModel;
use App\Services\Coach\CoachTools;
use App\Services\Coach\GeminiCoachModel;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => config(['services.anthropic.api_key' => null, 'services.gemini.api_key' => 'unit-test-value', 'services.gemini.model' => 'gemini-test', 'coach.model' => 'claude-sonnet-5-5']));

it('uses Gemini when only its key is saved, and Anthropic when that key is there', function () {
    expect(app(CoachModel::class))->toBeInstanceOf(GeminiCoachModel::class);
    config(['services.anthropic.api_key' => 'unit-test-value']);
    expect(app(CoachModel::class))->toBeInstanceOf(AnthropicCoachModel::class);
});

it('translates a tool round trip to Gemini and back', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
        ->push(['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'list_books', 'args' => []], 'thoughtSignature' => 'sig-1']]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 2]])
        ->push(['candidates' => [['content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['text' => 'You have one book.']]]]]])]);

    $model = app(CoachModel::class);
    $tools = app(CoachTools::class)->definitions();
    $messages = [['role' => 'user', 'content' => 'What books do I have?']];
    $first = $model->complete('Be brief.', $messages, $tools, 100);

    expect($first['stop_reason'])->toBe('tool_use')->and($first['content'][0]['name'])->toBe('list_books')->and($first['input_tokens'])->toBe(10);

    $messages[] = ['role' => 'assistant', 'content' => $first['content']];
    $messages[] = ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => $first['content'][0]['id'], 'content' => '{"books":[]}', 'is_error' => false]]];
    $second = $model->complete('Be brief.', $messages, $tools, 100);

    expect($second['content'])->toBe([['type' => 'text', 'text' => 'You have one book.']])->and($second['stop_reason'])->toBe('end_turn');

    [$one, $two] = Http::recorded()->map(fn (array $pair) => $pair[0])->all();
    expect($one->url())->toContain('/models/gemini-test:generateContent')->not->toContain('unit-test-value')
        ->and($one->body())->toContain('"name":"list_books"')
        ->and($two->body())->toContain('"thoughtSignature":"sig-1"')->toContain('"args":{}')->toContain('"functionResponse":{"name":"list_books"');
});

it('explains a refused key or a used-up free limit without leaking anything', function (int $status, string $text) {
    Http::fake(['*' => Http::response(['error' => ['message' => 'nope']], $status)]);

    expect(fn () => app(CoachModel::class)->complete('s', [['role' => 'user', 'content' => 'hi']], [], 10))->toThrow(BusinessRuleException::class, $text);
})->with([[429, 'reached their limit'], [403, 'not set up correctly'], [500, 'could not answer']]);
