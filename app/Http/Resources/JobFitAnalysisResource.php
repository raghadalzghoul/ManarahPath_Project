<?php

namespace App\Http\Resources;

use App\Services\Scope\JobScopeGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\JobFitAnalysis */
class JobFitAnalysisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $job = $this->jobPost;
        $senior = ($job?->scope['status'] ?? null) === JobScopeGuard::SENIOR;
        $version = $this->resumeVersion;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'match_score' => $this->match_score,
            'potential_score' => $this->potential_score,
            'summary' => $this->summary,
            'requirements' => $this->requirements ?? [],
            'recommendations' => $this->recommendations ?? [],
            'gaps_count' => $this->whenCounted('skillGaps'),
            'error_message' => $this->error_message,
            'job' => $job ? [
                'id' => $job->id,
                'title' => $job->title,
                'company_name' => $job->company_name,
                'level' => $job->level,
                'description' => $this->when($request->routeIs('job-fit.show'), $job->description),
                'warning' => $senior ? JobScopeGuard::seniorWarning() : null,
            ] : null,
            'cv' => $version
                ? ['kind' => 'version', 'id' => $version->id, 'title' => $version->title, 'type' => $version->type]
                : ($this->resume ? ['kind' => 'resume', 'id' => $this->resume->id, 'title' => $this->resume->title ?: pathinfo((string) $this->resume->original_filename, PATHINFO_FILENAME)] : null),
            'created_at' => $this->created_at,
        ];
    }
}
