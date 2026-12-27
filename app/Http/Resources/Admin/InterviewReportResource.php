<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewReportResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'overall_score' => $this->overall_score,
            'content_score' => $this->content_score,
            'language_score' => $this->language_score,
            'voice_score' => $this->voice_score,
            'facial_score' => $this->facial_score,
            'summary' => $this->summary,
            'strengths' => $this->strengths,
            'improvement_areas' => $this->improvement_areas,
            'practice_actions' => $this->practice_actions,
            'ai_meta' => $this->ai_meta,
            'created_at' => $this->dateTime($this->created_at),
        ];
    }
}
