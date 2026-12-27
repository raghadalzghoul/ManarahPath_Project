<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResumeAnalysisResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resume_id' => $this->resume_id,
            'resume_version_id' => $this->resume_version_id,
            'status' => $this->status,
            'overall_score' => $this->overall_score,
            'summary' => $this->summary,
            'strengths' => $this->strengths,
            'weaknesses' => $this->weaknesses,
            'parsing_issues' => $this->parsing_issues,
            'section_feedback' => $this->section_feedback,
            'recommendations' => $this->recommendations,
            'ai_meta' => $this->ai_meta,
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'resume' => $this->whenLoaded('resume', fn () => $this->resume ? [
                'id' => $this->resume->id,
                'title' => $this->resume->title,
                'original_filename' => $this->resume->original_filename,
            ] : null),
        ];
    }
}
