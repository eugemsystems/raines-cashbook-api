<?php

namespace App\Services\Coach;

/** The language model behind Coach. One real implementation (Anthropic); tests swap in a scripted one. */
interface CoachModel
{
    /**
     * @param  list<array<string, mixed>>  $messages  Anthropic-format messages
     * @param  list<array<string, mixed>>  $tools  tool definitions
     * @return array{content: list<array<string, mixed>>, stop_reason: string, input_tokens: int, output_tokens: int, model: string}
     */
    public function complete(string $system, array $messages, array $tools, int $maxTokens): array;
}
