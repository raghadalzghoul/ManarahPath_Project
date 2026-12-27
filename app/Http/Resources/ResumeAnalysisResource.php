<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A CV review, as its owner sees it. */
class ResumeAnalysisResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        $ready = $this->status === 'ready';

        return [
            'id' => $this->id,
            'resume_id' => $this->resume_id,
            'resume_version_id' => $this->resume_version_id,
            'status' => $this->status, // pending, processing, ready, failed
            'overall_score' => $this->overall_score,
            'ats_score' => $this->ai_meta['ats_score'] ?? null,
            'summary' => $this->summary,
            'checks' => $ready ? $this->parsing_issues : [],
            'strengths' => $ready ? $this->strengths : [],
            'weaknesses' => $ready ? $this->weaknesses : [],
            'sections' => $ready ? $this->section_feedback : [],
            'recommendations' => $ready ? $this->recommendations : [],
            'created_at' => $this->dateTime($this->created_at),
        ];
    }
}
