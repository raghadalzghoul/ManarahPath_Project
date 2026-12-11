<?php

namespace App\Jobs;

use App\Models\Interview;
use App\Services\Interview\InterviewReporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs when the interview ends: waits for the answers' analyses, then writes the report.
 */
class GenerateReportJob implements ShouldQueue
{
    use Queueable;

    // Each try waits 3 s for the last answers' analyses (about 1 minute in total).
    public int $tries = 20;

    public int $timeout = 90;

    public function __construct(public Interview $interview)
    {
    }

    public function handle(InterviewReporter $reporter): void
    {
        $stillWorking = $this->interview->turns()
            ->whereHas('analysis', fn ($query) => $query->whereIn('status', ['pending', 'processing']))
            ->exists();

        if ($stillWorking && $this->attempts() < $this->tries - 2) {
            $this->release(3); // try again in 3 seconds

            return;
        }

        $reporter->buildReport($this->interview);
    }

    public function failed(?Throwable $exception): void
    {
        $this->interview->report()->updateOrCreate([], ['status' => 'failed', 'summary' => '']);
    }
}
