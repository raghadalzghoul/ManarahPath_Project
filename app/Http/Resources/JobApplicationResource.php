<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\JobApplication */
class JobApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fit = $this->jobFitAnalysis;
        $version = $this->resumeVersion;

        return [
            'id' => $this->id,
            'company' => $this->company,
            'title' => $this->title,
            'job_url' => $this->job_url,
            'location' => $this->location,
            'status' => $this->status,
            'position' => $this->position,
            'applied_at' => $this->applied_at?->toDateString(),
            'interview_at' => $this->interview_at?->toIso8601String(),
            'notes' => $this->notes,
            'job_fit' => $fit ? ['id' => $fit->id, 'score' => $fit->match_score, 'status' => $fit->status] : null,
            'cv' => $version
                ? ['kind' => 'version', 'id' => $version->id, 'title' => $version->title]
                : ($this->resume ? ['kind' => 'resume', 'id' => $this->resume->id, 'title' => $this->resume->title ?: $this->resume->original_filename] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
