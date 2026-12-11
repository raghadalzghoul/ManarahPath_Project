<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One question (and its answer) as the candidate sees it.
 * No "meta" here: the AI's reasons and timings are for us, not for the candidate.
 */
class InterviewTurnResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'is_follow_up' => $this->isFollowUp(),
            'kind' => match (true) {
                $this->isClarification() => 'clarification', // the same question, explained more simply
                $this->isFollowUp() => 'follow_up',
                default => 'main',
            },
            'question_text' => $this->question_text,
            'answer_text' => $this->answer_text,
            'asked_at' => $this->dateTime($this->asked_at),
            'answered_at' => $this->dateTime($this->answered_at),

            // Always the same link: the endpoint returns the saved file, or streams it live.
            'audio_url' => route('interviews.audio', ['interview' => $this->interview_id, 'turn' => $this->id]),
        ];
    }
}