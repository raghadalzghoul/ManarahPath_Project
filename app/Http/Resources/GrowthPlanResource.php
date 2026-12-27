<?php

namespace App\Http\Resources;

use App\Models\GrowthPlanItem;
use App\Models\JobFitAnalysis;
use App\Models\ResumeVersion;
use App\Models\SkillGap;
use App\Http\Controllers\Api\SkillDevelopmentController;
use App\Services\Github\GithubEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\GrowthPlan */
class GrowthPlanResource extends JsonResource
{
    /**
     * The CV the candidate should update when they finish: the version used in the latest Job fit for this job.
     * An uploaded file can't be edited, so its improved version is used (or the upload, to improve it first).
     * For "my own goals" (no job): their most recently edited CV version.
     */
    private function editableCv(): ?array
    {
        $version = fn (?ResumeVersion $item) => $item ? ['kind' => 'version', 'id' => $item->id, 'title' => $item->title] : null;

        $analysis = JobFitAnalysis::with(['resume', 'resumeVersion'])
            ->where('user_id', $this->user_id)
            ->where('job_post_id', $this->job_post_id)
            ->where('status', JobFitAnalysis::STATUS_READY)
            ->latest('id')
            ->first();

        if ($analysis?->resumeVersion?->status === ResumeVersion::STATUS_READY) {
            return $version($analysis->resumeVersion);
        }

        if ($analysis?->resume) {
            $improved = $analysis->resume->latestImproved;

            return $improved?->status === ResumeVersion::STATUS_READY
                ? $version($improved)
                : ['kind' => 'upload', 'id' => $analysis->resume->id, 'title' => $analysis->resume->title];
        }

        return $version(ResumeVersion::where('user_id', $this->user_id)
            ->where('status', ResumeVersion::STATUS_READY)
            ->latest('updated_at')
            ->first());
    }

    public function toArray(Request $request): array
    {
        $items = ($this->relationLoaded('items') ? $this->items : $this->items()->get())->sortBy('position')->values();
        $done = $items->where('status', GrowthPlanItem::DONE);
        $total = $items->count();
        $showItems = $request->routeIs('growth-plans.show', 'growth-plans.items.update');
        $findings = $showItems ? GithubEvidence::latestFindings($this->user) : collect();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'job' => $this->jobPost ? [
                'id' => $this->jobPost->id,
                'title' => $this->jobPost->title,
                'company_name' => $this->jobPost->company_name,
                'own' => $this->jobPost->title === SkillGap::OWN_GOALS_TITLE,
            ] : null,
            'hours_per_week' => $this->hours_per_week,
            'summary' => $this->summary,
            'status' => $this->status,
            'generation_status' => $this->generation_status,
            'error_message' => $this->error_message,
            'target_date' => $this->target_date?->toDateString(),
            // The CV to add the learned skills to (the one compared with this job).
            'cv' => $this->when($showItems, fn () => $this->editableCv()),
            'progress' => [
                'done' => $done->count(),
                'total' => $total,
                'percent' => $total ? (int) round(100 * $done->count() / $total) : 0,
                'hours_done' => (int) $done->sum('estimated_hours'),
                'hours_total' => (int) $items->sum('estimated_hours'),
            ],
            'items' => $this->when($showItems, fn () => $items->map(fn ($item) => [
                'id' => $item->id,
                'type' => $item->type,
                'title' => $item->title,
                'description' => $item->description,
                'search_keywords' => $item->search_keywords ?? [],
                'estimated_hours' => $item->estimated_hours,
                'week' => $item->week,
                'proof' => $item->proof,
                'cv_project' => $item->cv_project,
                'status' => $item->status,
                'due_date' => $item->due_date?->toDateString(),
                'completed_at' => $item->completed_at,
                'skill' => $item->skillGap ? [
                    'id' => $item->skillGap->id,
                    'name' => $item->skillGap->skill_name,
                    'importance' => $item->skillGap->importance,
                    'status' => $item->skillGap->status,
                    'github' => SkillDevelopmentController::githubProof($item->skillGap->skill_name, $findings),
                ] : null,
            ])->values()),
            'created_at' => $this->created_at,
        ];
    }
}
