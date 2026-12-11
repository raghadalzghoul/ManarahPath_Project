<?php

namespace App\Jobs;

use App\Models\Interview;
use App\Services\Interview\InterviewFlow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs in the background right after an interview is created:
 * writes the question plan, then marks the interview "ready".
 * Then it starts GenerateQuestionAudioJob for the questions' voice.
 */
class PrepareInterviewJob implements ShouldQueue
{
    use Queueable;

    // Try again once if something unexpected breaks (e.g. the database was busy).
    public int $tries = 2;

    // Wait 3 seconds before the second try.
    public int $backoff = 3;

    // Stop the job if it runs longer than this (seconds).
    public int $timeout = 60;

    public function __construct(public Interview $interview)
    {
    }

    public function handle(InterviewFlow $flow): void
    {
        // Already prepared (or cancelled) → nothing to do.
        if ($this->interview->status !== Interview::STATUS_PREPARING) {
            return;
        }

        // If the AI fails, prepare() uses the fallback questions, so this almost never fails.
        $flow->prepare($this->interview);

        // The plan is ready → generate the questions' voice in the background.
        GenerateQuestionAudioJob::dispatch($this->interview);
    }

    /** Called when all tries failed: the frontend shows "Something went wrong, try again". */
    public function failed(?Throwable $exception): void
    {
        $this->interview->forceFill(['status' => Interview::STATUS_FAILED])->save();
    }
}