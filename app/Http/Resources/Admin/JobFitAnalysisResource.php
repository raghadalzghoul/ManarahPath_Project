<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobFitAnalysisResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'match_score' => $this->match_score,
            'potential_score' => $this->potential_score,
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'job_post' => new JobPostSummaryResource($this->whenLoaded('jobPost')),
            'skill_gaps_count' => $this->whenCounted('skillGaps'),

            // Details page only
            'summary' => $this->when($request->routeIs('admin.job-fit.show'), $this->summary),
            'requirements' => $this->when($request->routeIs('admin.job-fit.show'), $this->requirements),
            'error_message' => $this->when($request->routeIs('admin.job-fit.show'), $this->error_message),
            'job_scope' => $this->when($request->routeIs('admin.job-fit.show'), fn () => $this->jobPost?->scope),
            'matched_requirements' => $this->when($request->routeIs('admin.job-fit.show'), $this->matched_requirements),
            'missing_requirements' => $this->when($request->routeIs('admin.job-fit.show'), $this->missing_requirements),
            'recommendations' => $this->when($request->routeIs('admin.job-fit.show'), $this->recommendations),
            'ai_meta' => $this->when($request->routeIs('admin.job-fit.show'), $this->ai_meta),
            'resume' => $this->whenLoaded('resume', fn () => $this->resume ? [
                'id' => $this->resume->id,
                'title' => $this->resume->title,
                'original_filename' => $this->resume->original_filename,
            ] : null),
            'resume_version' => $this->whenLoaded('resumeVersion', fn () => $this->resumeVersion ? [
                'id' => $this->resumeVersion->id,
                'title' => $this->resumeVersion->title,
            ] : null),
            'skill_gaps' => SkillGapResource::collection($this->whenLoaded('skillGaps')),
        ];
    }
}
