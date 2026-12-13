<?php

namespace App\Services\Coach;

use App\Exceptions\BusinessRuleException;
use App\Services\Ai\AiKeyPool;
use App\Services\Ai\AiKeysBusy;
use Illuminate\Support\Facades\Http;

/** Calls the Anthropic Messages API with tool use. The key comes from Settings (coach.api_key), never from a request. */
class AnthropicCoachModel implements CoachModel
{
    public function __construct(private readonly AiKeyPool $keys) {}

    public function complete(string $system, array $messages, array $tools, int $maxTokens): array
    {
        if (! $this->keys->has('anthropic')) {
            throw new BusinessRuleException('coach_unavailable', 'AI is not set up yet. Please try again later.');
        }

        $model = (string) (config('coach.model') ?: 'claude-sonnet-5-5');

        try {
            $response = $this->keys->send('anthropic', fn (string $key) => Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => (string) config('coach.api_version')])
                ->timeout((int) config('coach.timeout_seconds', 60))
                ->post((string) config('coach.api_url'), ['model' => $model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => $messages, 'tools' => $tools]))
                ->throw();
        } catch (AiKeysBusy $e) {
            throw new BusinessRuleException('coach_unavailable', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            throw new BusinessRuleException('coach_unavailable', 'AI could not answer right now. Please try again.');
        }

        $body = (array) $response->json();

        return [
            'content' => array_values((array) ($body['content'] ?? [])),
            'stop_reason' => (string) ($body['stop_reason'] ?? 'end_turn'),
            'input_tokens' => (int) ($body['usage']['input_tokens'] ?? 0),
            'output_tokens' => (int) ($body['usage']['output_tokens'] ?? 0),
            'model' => (string) ($body['model'] ?? $model),
        ];
    }
}
