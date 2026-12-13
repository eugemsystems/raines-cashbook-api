<?php

namespace App\Services\Coach;

use App\Exceptions\BusinessRuleException;
use App\Services\Ai\AiKeyPool;
use App\Services\Ai\AiKeysBusy;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use stdClass;

/**
 * The same assistant on Google Gemini, which has a free tier. The rest of the app speaks the Anthropic message shape,
 * so this translates it both ways. Tool use maps to Gemini function calls; Gemini's `thoughtSignature` is carried on
 * the tool_use block because it must be sent back with the call on the next turn.
 */
class GeminiCoachModel implements CoachModel
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** The parts of JSON Schema Gemini's function declarations accept. */
    private const SCHEMA_KEYS = ['type', 'description', 'enum', 'properties', 'required', 'items', 'minimum', 'maximum', 'nullable'];

    public function __construct(private readonly AiKeyPool $keys) {}

    public function complete(string $system, array $messages, array $tools, int $maxTokens): array
    {
        if (! $this->keys->has('gemini')) {
            throw new BusinessRuleException('coach_unavailable', 'AI is not set up yet. Please try again later.');
        }

        $chosen = (string) config('coach.model');
        $model = str_starts_with($chosen, 'gemini') ? $chosen : (string) config('services.gemini.model');

        $request = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $this->contents($messages),
            // Gemini counts its own reasoning against this limit, so leave it more room than the answer needs.
            'generationConfig' => ['maxOutputTokens' => max($maxTokens, 4096)],
        ];

        if ($tools !== []) {
            $request['tools'] = [['functionDeclarations' => array_map($this->declaration(...), $tools)]];
        }

        try {
            // One key after another until one answers: a key that reached its free limit rests meanwhile.
            $response = $this->keys->send('gemini', fn (string $key) => Http::withHeaders(['x-goog-api-key' => $key])
                ->timeout((int) config('coach.timeout_seconds', 60))
                ->post(self::URL.rawurlencode($model).':generateContent', $request))
                ->throw();
        } catch (AiKeysBusy $e) {
            throw new BusinessRuleException('coach_unavailable', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $status = $e instanceof RequestException ? $e->response->status() : 0;

            throw new BusinessRuleException('coach_unavailable', match (true) {
                $status === 429 => 'The free AI limit has been reached. Please try again in a little while.',
                in_array($status, [400, 401, 403, 404], true) => 'AI is not set up correctly. Please contact support.',
                default => 'AI could not answer right now. Please try again.',
            });
        }

        $body = (array) $response->json();
        $content = [];
        $calls = 0;

        foreach ((array) data_get($body, 'candidates.0.content.parts', []) as $part) {
            if (isset($part['functionCall'])) {
                $calls++;
                $content[] = array_filter([
                    'type' => 'tool_use',
                    'id' => (string) ($part['functionCall']['id'] ?? 'call_'.bin2hex(random_bytes(6))),
                    'name' => (string) ($part['functionCall']['name'] ?? ''),
                    'input' => (array) ($part['functionCall']['args'] ?? []),
                    'signature' => $part['thoughtSignature'] ?? null,
                    'provider_id' => $part['functionCall']['id'] ?? null,
                ], fn (mixed $v): bool => $v !== null);
            } elseif (isset($part['text']) && ! ($part['thought'] ?? false)) {
                $content[] = ['type' => 'text', 'text' => (string) $part['text']];
            }
        }

        $usage = (array) ($body['usageMetadata'] ?? []);

        return [
            'content' => $content,
            'stop_reason' => $calls > 0 ? 'tool_use' : 'end_turn',
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
            'model' => (string) ($body['modelVersion'] ?? $model),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function contents(array $messages): array
    {
        $contents = [];
        $calls = [];

        foreach ($messages as $message) {
            $blocks = is_string($message['content']) ? [['type' => 'text', 'text' => $message['content']]] : (array) $message['content'];
            $parts = [];

            foreach ($blocks as $block) {
                switch ($block['type'] ?? '') {
                    case 'text':
                        $parts[] = ['text' => (string) $block['text']];
                        break;
                    case 'image':
                    case 'document':
                        $parts[] = ['inlineData' => ['mimeType' => (string) $block['source']['media_type'], 'data' => (string) $block['source']['data']]];
                        break;
                    case 'tool_use':
                        $calls[$block['id']] = $block;
                        $call = ['name' => $block['name'], 'args' => (object) $block['input']];

                        if (isset($block['provider_id'])) {
                            $call['id'] = $block['provider_id'];
                        }

                        $parts[] = ['functionCall' => $call] + (isset($block['signature']) ? ['thoughtSignature' => $block['signature']] : []);
                        break;
                    case 'tool_result':
                        $call = $calls[$block['tool_use_id']] ?? [];
                        $result = json_decode((string) $block['content'], true);
                        $answer = ['name' => (string) ($call['name'] ?? ''), 'response' => (object) (is_array($result) ? $result : ['result' => $block['content']])];

                        if (isset($call['provider_id'])) {
                            $answer['id'] = $call['provider_id'];
                        }

                        $parts[] = ['functionResponse' => $answer];
                        break;
                }
            }

            if ($parts !== []) {
                $contents[] = ['role' => $message['role'] === 'assistant' ? 'model' : 'user', 'parts' => $parts];
            }
        }

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $tool
     * @return array<string, mixed>
     */
    private function declaration(array $tool): array
    {
        $declaration = ['name' => $tool['name'], 'description' => $tool['description']];
        $schema = $this->schema((array) $tool['input_schema']);

        // A function without arguments is declared without parameters; Gemini refuses an empty object.
        if (isset($schema['properties'])) {
            $declaration['parameters'] = $schema;
        }

        return $declaration;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function schema(array $schema): array
    {
        $out = array_intersect_key($schema, array_flip(self::SCHEMA_KEYS));

        // ["string", "null"] is written as a nullable string.
        if (is_array($out['type'] ?? null)) {
            $out['nullable'] = in_array('null', $out['type'], true);
            $out['type'] = array_values(array_diff($out['type'], ['null']))[0] ?? 'string';
        }

        if (array_key_exists('properties', $out)) {
            $properties = $out['properties'] instanceof stdClass ? [] : (array) $out['properties'];

            if ($properties === []) {
                unset($out['properties'], $out['required']);
            } else {
                $out['properties'] = array_map(fn (mixed $p): array => $this->schema((array) $p), $properties);
            }
        }

        if (isset($out['items'])) {
            $out['items'] = $this->schema((array) $out['items']);
        }

        if (($out['required'] ?? null) === []) {
            unset($out['required']);
        }

        return $out;
    }
}
