<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_title' => $this->job_snapshot['title'] ?? null,
            'job_snapshot' => $this->when($request->routeIs('admin.interviews.show'), $this->job_snapshot),
            'language' => $this->language,
            'interview_type' => $this->interview_type, // technical, behavioral, mixed
            'status' => $this->status,                 // draft, in_progress, processing, completed, cancelled, failed
            'time_limit_seconds' => $this->time_limit_seconds,
            'duration_seconds' => $this->duration_seconds,
            'ended_reason' => $this->ended_reason,
            'started_at' => $this->dateTime($this->started_at),
            'ended_at' => $this->dateTime($this->ended_at),
            'created_at' => $this->dateTime($this->created_at),

            'user' => new UserSummaryResource($this->whenLoaded('user')),
            'job_post' => new JobPostSummaryResource($this->whenLoaded('jobPost')),
            'turns_count' => $this->whenCounted('turns'),
            'overall_score' => $this->whenLoaded('report', fn () => $this->report?->overall_score),

            // Details page only
            'report' => new InterviewReportResource($this->whenLoaded('report')),
            'turns' => InterviewTurnResource::collection($this->whenLoaded('turns')),
            // The video itself is never sent, only its status.
            'recording' => $this->whenLoaded('recording', fn () => $this->recording ? [
                'status' => $this->recording->status,
                'duration_seconds' => $this->recording->duration_seconds,
                'size_bytes' => $this->recording->size_bytes,
                'expires_at' => $this->dateTime($this->recording->expires_at),
                'deleted_at' => $this->dateTime($this->recording->deleted_at),
            ] : null),
        ];
    }
}
