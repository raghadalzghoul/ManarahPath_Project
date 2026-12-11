<?php

namespace App\Jobs;

use App\Models\ResumeAnalysis;
use App\Services\Resume\ResumeAnalyst;
use App\Services\Resume\ResumeChecks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * A general CV review: automatic checks (ATS) + the AI recruiter.
 * Final score = 80% the recruiter's score + 20% the automatic checks.
 */
class AnalyzeResumeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 120;

    public function __construct(public ResumeAnalysis $analysis)
    {
    }

    public function handle(ResumeChecks $checks, ResumeAnalyst $analyst): void
    {
        $analysis = $this->analysis;

        if ($analysis->status === 'ready') {
            return;
        }

        $analysis->forceFill(['status' => 'processing'])->save();

        $text = (string) $analysis->resume?->extracted_text;
        $results = $checks->run($text);
        $atsScore = $checks->score($results);

        $review = $analyst->review($text, $results);
        $data = $review['data'];

        $analysis->forceFill([
            'status' => 'ready',
            'overall_score' => (int) round(0.8 * $data['overall_score'] + 0.2 * $atsScore),
            'summary' => $data['summary'],
            'parsing_issues' => $results,
            'strengths' => $data['strengths'],
            'weaknesses' => $data['weaknesses'],
            'section_feedback' => $data['sections'],
            'recommendations' => $data['recommendations'],
            'ai_meta' => $review['meta'] + ['ai_score' => $data['overall_score'], 'ats_score' => $atsScore],
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->analysis->forceFill(['status' => 'failed'])->save();
    }
}
