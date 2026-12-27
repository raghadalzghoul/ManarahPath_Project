<?php

namespace App\Jobs;

use App\Models\JobFitAnalysis;
use App\Models\SkillGap;
use App\Services\Github\GithubEvidence;
use App\Services\JobFit\JobFitAnalyst;
use App\Services\Resume\ResumeContent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Compares the chosen CV with the job post, then saves the gaps for Skill Development. */
class AnalyzeJobFitJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 150;

    public function __construct(public JobFitAnalysis $analysis)
    {
    }

    public function handle(JobFitAnalyst $analyst): void
    {
        $analysis = $this->analysis;

        if ($analysis->status === JobFitAnalysis::STATUS_READY) {
            return;
        }

        $analysis->forceFill(['status' => JobFitAnalysis::STATUS_PROCESSING])->save();

        $job = $analysis->jobPost;
        $cvText = $analysis->resumeVersion
            ? ResumeContent::toText((array) $analysis->resumeVersion->content)
            : (string) $analysis->resume?->extracted_text;

        // What the candidate's public GitHub repositories show (latest scan), for the "potential" score.
        $github = GithubEvidence::summary(GithubEvidence::latestFindings($analysis->user));

        $result = $analyst->analyze($job->only(['title', 'company_name', 'description']), $cvText, $github);
        $requirements = $result['data']['requirements'];

        DB::transaction(function () use ($analysis, $job, $result, $requirements) {
            $analysis->forceFill([
                'status' => JobFitAnalysis::STATUS_READY,
                'match_score' => JobFitAnalyst::score($requirements),
                'potential_score' => JobFitAnalyst::hasGithubEvidence($requirements) ? JobFitAnalyst::score($requirements, true) : null,
                'summary' => $result['data']['summary'],
                'requirements' => $requirements,
                'matched_requirements' => array_values(array_filter($requirements, fn ($item) => $item['status'] === JobFitAnalyst::MET)),
                'missing_requirements' => array_values(array_filter($requirements, fn ($item) => $item['status'] !== JobFitAnalyst::MET)),
                'recommendations' => $result['data']['recommendations'],
                'error_message' => null,
                'ai_meta' => $result['meta'],
            ])->save();

            // The gaps of this job (for Skill Development): the latest analysis replaces the open ones.
            SkillGap::where('job_post_id', $job->id)->where('status', 'open')->delete();

            foreach (JobFitAnalyst::gaps($requirements) as $gap) {
                SkillGap::updateOrCreate(
                    ['job_post_id' => $job->id, 'skill_name' => $gap['skill_name']],
                    [
                        'user_id' => $analysis->user_id,
                        'job_fit_analysis_id' => $analysis->id,
                        'importance' => $gap['importance'],
                        'reason' => $gap['reason'],
                    ]
                );
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        $this->analysis->forceFill([
            'status' => JobFitAnalysis::STATUS_FAILED,
            'error_message' => 'The analysis didn\'t finish. Please try again.',
        ])->save();
    }
}
