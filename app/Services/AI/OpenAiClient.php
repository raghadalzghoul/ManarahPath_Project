<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the OpenAI Responses API and always returns JSON in the shape we ask for.
 *
 * Usage:
 *   $result = $client->json('next_step', $schema, $messages, ['timeout' => 4]);
 *   $result['data']  -> the JSON answer as a PHP array
 *   $result['meta']  -> model, time in ms, tokens used
 */
class OpenAiClient
{
    /**
     * @param  string  $name      A short name for the answer shape, e.g. "question_plan".
     * @param  array   $schema    JSON Schema the answer must follow.
     * @param  array   $messages  [['role' => 'developer'|'user', 'content' => '...'], ...]
     * @param  array   $options   model, effort (none|low|medium), max_tokens, timeout, cache_key
     *
     * @throws AiException
     */
    public function json(string $name, array $schema, array $messages, array $options = []): array
    {
        $key = config('services.openai.key');

        if (blank($key)) {
            throw new AiException('OPENAI_API_KEY is missing in .env');
        }

        $startedAt = microtime(true);

        try {
            $response = Http::withToken($key)
                ->baseUrl(config('services.openai.url'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($options['timeout'] ?? 10)
                ->post('/responses', array_filter([
                    'model' => $options['model'] ?? config('interview.ai.model'),
                    'input' => $messages,
                    'reasoning' => ['effort' => $options['effort'] ?? 'none'],
                    'max_output_tokens' => $options['max_tokens'] ?? 500,
                    'store' => false,
                    'service_tier' => $options['service_tier'] ?? config('interview.ai.service_tier'),
                    // Same key for the same interview = better chance of a cache hit (faster + cheaper).
                    'prompt_cache_key' => $options['cache_key'] ?? null,
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => $name,
                            'schema' => $schema,
                            'strict' => true,
                        ],
                    ],
                ], fn ($value) => $value !== null));
        } catch (ConnectionException $e) {
            throw new AiException('Could not reach OpenAI: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new AiException(
                'OpenAI error '.$response->status().': '.$response->json('error.message', 'unknown error')
            );
        }

        $body = $response->json();

        if (($body['status'] ?? null) !== 'completed') {
            $reason = $body['incomplete_details']['reason'] ?? $body['status'] ?? 'unknown';
            throw new AiException("OpenAI answer is incomplete ({$reason}).");
        }

        $data = json_decode($this->outputText($body), true);

        if (! is_array($data)) {
            throw new AiException('OpenAI did not return valid JSON.');
        }

        return [
            'data' => $data,
            'meta' => [
                'model' => $body['model'] ?? null,
                'ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'input_tokens' => $body['usage']['input_tokens'] ?? null,
                'cached_tokens' => $body['usage']['input_tokens_details']['cached_tokens'] ?? 0,
                'output_tokens' => $body['usage']['output_tokens'] ?? null,
                'service_tier' => $body['service_tier'] ?? null,
            ],
        ];
    }

    /** The answer text is inside output[] -> message -> content[] -> output_text. */
    private function outputText(array $body): string
    {
        foreach ($body['output'] ?? [] as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw new AiException('The AI refused: '.($part['refusal'] ?? ''));
                }

                if (($part['type'] ?? null) === 'output_text') {
                    return $part['text'];
                }
            }
        }

        throw new AiException('OpenAI answer had no text.');
    }
}