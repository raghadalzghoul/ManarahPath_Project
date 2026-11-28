<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SkillGapResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'skill_name' => $this->skill_name,
            'importance' => $this->importance, // high, medium, low
            'reason' => $this->reason,
            'status' => $this->status,         // open, in_progress, closed
            'job_fit_analysis_id' => $this->job_fit_analysis_id,
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'job_post' => new JobPostSummaryResource($this->whenLoaded('jobPost')),
        ];
    }
}
