<?php

namespace App\Services\Interview;

use App\Services\AI\AiException;
use App\Services\AI\ElevenLabsClient;
use App\Services\AI\VoiceQuotaException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Is the interviewer's voice (ElevenLabs) working right now?
 * Checked before an interview is created or started, so a candidate never wastes an interview.
 *
 * How: a tiny real request ("Hi", about 2 credits), remembered for a few minutes.
 * A real request is the only reliable test: the account can have credits while the KEY
 * has reached its own credit limit, and only a real request shows that.
 */
class VoiceStatus
{
    public const MESSAGE = 'Voice interviews are paused right now because our voice service is unavailable. '
        .'Please try again later. This didn\'t use any of your interviews.';

    private const DOWN_KEY = 'voice-status:down';  // reason, when it's down
    private const OK_KEY = 'voice-status:ok';

    private const DOWN_MINUTES = 5;  // after a quota/key error
    private const OK_MINUTES = 5;

    public function __construct(private ElevenLabsClient $tts)
    {
    }

    /**
     * @param  bool  $fresh  true = ignore what we remember and test now
     * @return array{available: bool, reason: ?string, message: ?string}
     */
    public function check(bool $fresh = false): array
    {
        if (blank(config('services.elevenlabs.key'))) {
            return self::down('not_configured');
        }

        if (! $fresh) {
            if ($reason = Cache::get(self::DOWN_KEY)) {
                return self::down($reason);
            }
            if (Cache::get(self::OK_KEY)) {
                return self::up();
            }
        }

        try {
            $this->tts->speak('Hi', 'en', 'live');
        } catch (VoiceQuotaException) {
            return self::down('quota'); // markDown() was already called by the client
        } catch (AiException $e) {
            // Network / ElevenLabs down: remember it only briefly, it may come back soon.
            Log::warning('Voice check failed.', ['error' => $e->getMessage()]);
            Cache::put(self::DOWN_KEY, 'unreachable', now()->addMinute());
            Cache::forget(self::OK_KEY);

            return self::down('unreachable');
        }

        Cache::forget(self::DOWN_KEY);
        Cache::put(self::OK_KEY, true, now()->addMinutes(self::OK_MINUTES));

        return self::up();
    }

    /** Called by ElevenLabsClient whenever ElevenLabs refuses because of credits or the key. */
    public static function markDown(string $reason, string $detail = ''): void
    {
        if (! Cache::has(self::DOWN_KEY)) {
            Log::error("ElevenLabs is refusing requests ({$reason}). Check the credits and the API key's credit limit.", [
                'detail' => $detail,
            ]);
        }

        Cache::put(self::DOWN_KEY, $reason, now()->addMinutes(self::DOWN_MINUTES));
        Cache::forget(self::OK_KEY);
    }

    private static function up(): array
    {
        return ['available' => true, 'reason' => null, 'message' => null];
    }

    private static function down(string $reason): array
    {
        return ['available' => false, 'reason' => $reason, 'message' => self::MESSAGE];
    }
}
