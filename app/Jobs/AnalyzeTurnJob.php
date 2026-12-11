<?php

namespace App\Jobs;

use App\Models\TurnAnalysis;
use App\Services\Interview\InterviewReporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs right after an answer, WHILE the interview goes on:
 * analyzes that answer, so the report is ready a few seconds after the end.
 */
class AnalyzeTurnJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 90;

    public function __construct(public TurnAnalysis $analysis)
    {
    }

    public function handle(InterviewReporter $reporter): void
    {
        if ($this->analysis->status === 'ready') {
            return;
        }

        $this->analysis->forceFill(['status' => 'processing'])->save();

        $reporter->analyzeTurn($this->analysis);
    }

    /** The report then simply leaves this answer out. */
    public function failed(?Throwable $exception): void
    {
        $this->analysis->forceFill(['status' => 'failed'])->save();
    }
}
