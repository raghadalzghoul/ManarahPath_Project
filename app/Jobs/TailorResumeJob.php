<?php

namespace App\Jobs;

use App\Models\JobFitAnalysis;
use App\Models\ResumeVersion;
use App\Services\Resume\ResumeContent;
use App\Services\Resume\ResumeTailor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

/** Prepares a CV version tailored to the job of a Job-Fit analysis, in the background. */
class TailorResumeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 200;

    public function __construct(public ResumeVersion $version)
    {
    }

    public function handle(ResumeTailor $tailor): void
    {
        $version = $this->version;

        if ($version->status === ResumeVersion::STATUS_READY) {
            return;
        }

        $version->forceFill(['status' => ResumeVersion::STATUS_PROCESSING])->save();

        $analysis = JobFitAnalysis::with(['jobPost', 'resume', 'resumeVersion'])
            ->find($version->ai_meta['job_fit_analysis_id'] ?? null);

        if (! $analysis?->jobPost) {
            throw new RuntimeException('The Job-Fit analysis of this tailored CV is gone.');
        }

        // The CV that was analyzed: a version (structured) or an uploaded file (text).
        if ($analysis->resumeVersion?->content) {
            $sourceText = ResumeContent::toText($analysis->resumeVersion->content);
            $source = json_encode($analysis->resumeVersion->content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $sourceText = (string) $analysis->resume?->extracted_text;
            $source = $sourceText;
        }

        $result = $tailor->tailor(
            $analysis->jobPost->only(['title', 'company_name', 'description']),
            $source,
            $sourceText,
            $analysis->requirements ?? []
        );

        $version->forceFill([
            'status' => ResumeVersion::STATUS_READY,
            'content' => $result['data']['cv'],
            'changes' => $result['data']['changes'],
            'to_do' => $result['data']['to_do'],
            'error_message' => null,
            'ai_meta' => array_merge($version->ai_meta ?? [], $result['meta']),
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->version->forceFill([
            'status' => ResumeVersion::STATUS_FAILED,
            'error_message' => 'The tailored CV wasn\'t created. Please try again.',
        ])->save();
    }
}
