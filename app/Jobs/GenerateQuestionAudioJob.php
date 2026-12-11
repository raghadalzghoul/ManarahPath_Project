<?php

namespace App\Jobs;

use App\Models\Interview;
use App\Services\AI\AiException;
use App\Services\Interview\QuestionAudio;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Runs right after the plan is ready: pre-generates the voice of every planned question,
 * so the candidate hears each question instantly. If it fails, audio is generated live instead.
 */
class GenerateQuestionAudioJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    // 7 questions × a few seconds each, with room to spare.
    public int $timeout = 180;

    public function __construct(public Interview $interview)
    {
    }

    public function handle(QuestionAudio $audio): void
    {
        // The interview is over: no need for audio anymore.
        if (in_array($this->interview->status, [
            Interview::STATUS_COMPLETED,
            Interview::STATUS_CANCELLED,
            Interview::STATUS_FAILED,
        ], true)) {
            return;
        }

        // The fixed sentences first: made once, then every interview reuses them (instant after the first time).
        foreach (['filler', 'clarify', 'closing'] as $clip) {
            try {
                $audio->clip($clip, $this->interview->language);
            } catch (AiException $e) {
                Log::warning("Clip \"{$clip}\" ({$this->interview->language}) failed.", ['error' => $e->getMessage()]);
            }
        }

        $audio->generatePlan($this->interview);
    }
}
