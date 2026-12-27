<?php

namespace App\Jobs;

use App\Models\GrowthPlan;
use App\Models\JobFitAnalysis;
use App\Models\SkillGap;
use App\Services\Resume\ResumeContent;
use App\Services\Skills\GrowthPlanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Writes the steps of a learning plan (in the background), then places them on weeks. */
class GenerateGrowthPlanJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public int $timeout = 150;

    private const IMPORTANCE_ORDER = ['high' => 0, 'medium' => 1, 'low' => 2];

    public function __construct(public GrowthPlan $plan)
    {
    }

    public function handle(GrowthPlanner $planner): void
    {
        $plan = $this->plan;

        if ($plan->generation_status === GrowthPlan::GENERATION_READY) {
            return;
        }

        $plan->forceFill(['generation_status' => GrowthPlan::GENERATION_PROCESSING])->save();

        $gaps = SkillGap::where('user_id', $plan->user_id)
            ->where('job_post_id', $plan->job_post_id)
            ->where('status', '!=', SkillGap::CLOSED)
            ->get()
            ->sortBy(fn ($gap) => self::IMPORTANCE_ORDER[$gap->importance] ?? 3)
            ->values();

        $result = $planner->plan(
            (string) $plan->jobPost?->title,
            $gaps->map(fn ($gap) => ['name' => $gap->skill_name, 'importance' => $gap->importance, 'reason' => $gap->reason])->all(),
            $plan->hours_per_week,
            $this->cvText($plan)
        );

        DB::transaction(function () use ($plan, $gaps, $result) {
            $plan->items()->delete();

            $hoursBefore = 0;
            $start = now()->startOfDay();
            $lastDue = $start;

            foreach ($result['data']['steps'] as $position => $step) {
                $gap = $gaps->first(fn ($item) => mb_strtolower($item->skill_name) === mb_strtolower($step['skill']))
                    ?? $gaps->first(fn ($item) => str_contains(mb_strtolower($step['skill']), mb_strtolower($item->skill_name)));

                // The week in which this step is finished, with the candidate's hours per week.
                $hoursBefore += $step['estimated_hours'];
                $week = (int) max(1, ceil($hoursBefore / max(1, $plan->hours_per_week)));
                $due = $start->copy()->addWeeks($week)->subDay();
                $lastDue = $due->greaterThan($lastDue) ? $due : $lastDue;

                $plan->items()->create([
                    'skill_gap_id' => $gap?->id,
                    'type' => $step['type'],
                    'title' => $step['title'],
                    'description' => $step['description'],
                    'search_keywords' => $step['search_keywords'],
                    'estimated_hours' => $step['estimated_hours'],
                    'week' => $week,
                    'proof' => $step['proof'],
                    'cv_project' => $step['cv_project'],
                    'position' => $position,
                    'status' => 'todo',
                    'due_date' => $due,
                ]);
            }

            $plan->forceFill([
                'generation_status' => GrowthPlan::GENERATION_READY,
                'summary' => $result['data']['summary'],
                'target_date' => $lastDue,
                'error_message' => null,
                'ai_meta' => $result['meta'],
            ])->save();
        });
    }

    /** What the candidate already knows: the CV of the latest Job-Fit for this job, or their latest CV. */
    private function cvText(GrowthPlan $plan): ?string
    {
        $analysis = JobFitAnalysis::with(['resume', 'resumeVersion'])
            ->where('user_id', $plan->user_id)
            ->where('job_post_id', $plan->job_post_id)
            ->where('status', JobFitAnalysis::STATUS_READY)
            ->latest('id')
            ->first();

        if ($analysis?->resumeVersion?->content) {
            return ResumeContent::toText($analysis->resumeVersion->content);
        }

        return $analysis?->resume?->extracted_text
            ?? $plan->user->resumes()->where('status', 'ready')->latest('id')->value('extracted_text');
    }

    public function failed(?Throwable $exception): void
    {
        $this->plan->forceFill([
            'generation_status' => GrowthPlan::GENERATION_FAILED,
            'error_message' => 'The plan wasn\'t created. Please try again.',
        ])->save();
    }
}
