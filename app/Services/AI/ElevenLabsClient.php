<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;

/**
 * Text → speech with ElevenLabs. Only talks to the provider; it does not save files.
 */
class ElevenLabsClient
{
    /**
     * The whole audio file at once (used before the interview).
     *
     * @param  string  $type  "planned" (best quality) or "live" (fastest)
     * @return array{audio: string, meta: array}
     *
     * @throws AiException
     */
    public function speak(string $text, string $language, string $type = 'planned'): array
    {
        $started = microtime(true);
        [$voice, $model] = $this->voice($language, $type);

        $audio = $this->send("/text-to-speech/{$voice}", $text, $model)->body();

        return [
            'audio' => $audio,
            'meta' => [
                'model' => $model,
                'voice' => $voice,
                'ms' => (int) ((microtime(true) - $started) * 1000),
                'bytes' => strlen($audio),
            ],
        ];
    }

    /**
     * The audio as a stream: playback can start after the first chunk (used during the interview).
     *
     * @throws AiException  before any audio is sent, so the caller can still answer with an error
     */
    public function stream(string $text, string $language, string $type = 'live'): StreamInterface
    {
        [$voice, $model] = $this->voice($language, $type);

        return $this->send("/text-to-speech/{$voice}/stream", $text, $model, stream: true)
            ->toPsrResponse()
            ->getBody();
    }

    /**
     * A single-use token: lets the BROWSER stream the microphone to ElevenLabs without seeing our key.
     *
     * @throws AiException
     */
    public function sttToken(int $maxSessionSeconds): string
    {
        try {
            $response = $this->http()
                ->timeout(5)
                ->withQueryParameters(['max_session_duration_seconds' => $maxSessionSeconds])
                ->post('/single-use-token/realtime_scribe');
        } catch (ConnectionException $e) {
            throw new AiException('ElevenLabs connection failed: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed() || blank($response->json('token'))) {
            throw new AiException("ElevenLabs token error {$response->status()}: "
                .$response->json('detail.message', $response->body()));
        }

        return $response->json('token');
    }

    /** [voice id, model] for this language and type, from config/interview.php. */
    private function voice(string $language, string $type): array
    {
        $voice = config("interview.tts.{$language}") ?? config('interview.tts.en');

        return [$voice['voice'], $voice["{$type}_model"]];
    }

    /** @throws AiException */
    private function send(string $url, string $text, string $model, bool $stream = false): Response
    {
        try {
            $response = $this->http()
                ->accept('audio/mpeg')
                ->timeout((int) config('interview.tts.timeout_seconds'))
                ->withOptions(['stream' => $stream]) // true = don't wait for the whole file
                ->withQueryParameters(['output_format' => config('interview.tts.output_format')])
                ->post($url, ['text' => $text, 'model_id' => $model]);
        } catch (ConnectionException $e) {
            throw new AiException('ElevenLabs connection failed: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new AiException("ElevenLabs error {$response->status()}: "
                .$response->json('detail.message', $response->body()));
        }

        return $response;
    }

    /**
     * The key + base URL, shared by every request.
     *
     * @throws AiException
     */
    private function http(): PendingRequest
    {
        $key = config('services.elevenlabs.key');

        if (blank($key)) {
            throw new AiException('ELEVENLABS_API_KEY is missing.');
        }

        return Http::withHeaders(['xi-api-key' => $key])
            ->baseUrl(config('services.elevenlabs.url'))
            ->connectTimeout(3);
    }
}
