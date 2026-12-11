<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use App\Models\Interview;
use App\Services\Scope\JobScopeGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An interview as the CANDIDATE sees it.
 * ⚠️ Never send question_plan: the candidate would see all the coming questions.
 */
class InterviewResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        $isRunning = $this->status === Interview::STATUS_IN_PROGRESS;

        return [
            'id' => $this->id,
            'status' => $this->status, // preparing, ready, in_progress, completed, failed, cancelled
            'language' => $this->language,
            'interview_type' => $this->interview_type,
            'experience_years' => $this->experience_years,
            'job' => [
                'title' => $this->job_snapshot['title'] ?? null,
                'company_name' => $this->job_snapshot['company_name'] ?? null,
                'level' => $this->job_snapshot['scope']['level'] ?? null, // entry, junior, mid, senior
                // An IT job that expects more experience than a fresh graduate has.
                'level_warning' => ($this->job_snapshot['scope']['status'] ?? null) === JobScopeGuard::SENIOR
                    ? JobScopeGuard::seniorWarning()
                    : null,
            ],

            // Timing (the server is the clock; React only displays it)
            'time_limit_seconds' => $this->time_limit_seconds,
            'seconds_left' => $isRunning ? $this->secondsLeft() : null,
            'warning_seconds' => config('interview.warning_seconds'),
            'max_answer_seconds' => config('interview.max_answer_seconds'),

            'started_at' => $this->dateTime($this->started_at),
            'ended_at' => $this->dateTime($this->ended_at),
            'duration_seconds' => $this->duration_seconds,
            'ended_reason' => $this->ended_reason,
            'created_at' => $this->dateTime($this->created_at),

            // The fixed voice clips for this language (React plays them; no URL building on its side).
            'clips' => [
                'filler' => route('interviews.clip', ['name' => 'filler', 'language' => $this->language]),
                'closing' => route('interviews.clip', ['name' => 'closing', 'language' => $this->language]),
                'clarify' => route('interviews.clip', ['name' => 'clarify', 'language' => $this->language]),
            ],

            // While running: only the question being asked now.
            'current_turn' => $this->when(
                $isRunning,
                fn () => ($turn = $this->turns()->whereNull('answered_at')->latest('position')->first())
                    ? new InterviewTurnResource($turn)
                    : null
            ),

            // After the interview (history page): all questions and answers.
            'turns' => InterviewTurnResource::collection($this->whenLoaded('turns')),
            'turns_count' => $this->whenCounted('turns'),
        ];
    }
}