<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One question + answer in an interview, with its AI analysis. */
class InterviewTurnResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'follow_up_to_id' => $this->follow_up_to_id,
            'question_text' => $this->question_text,
            'answer_text' => $this->answer_text,
            'asked_at' => $this->dateTime($this->asked_at),
            'answered_at' => $this->dateTime($this->answered_at),

            'analysis' => $this->whenLoaded('analysis', fn () => $this->analysis ? [
                'status' => $this->analysis->status,
                'is_reliable' => $this->analysis->is_reliable,
                'overall_score' => $this->analysis->overall_score,
                'content_score' => $this->analysis->content_score,
                'voice_score' => $this->analysis->voice_score,
                'facial_score' => $this->analysis->facial_score,
                'speech_pace_wpm' => $this->analysis->speech_pace_wpm,
                'filler_word_count' => $this->analysis->filler_word_count,
                'longest_pause_ms' => $this->analysis->longest_pause_ms,
                'eye_contact_pct' => $this->analysis->eye_contact_pct,
                'smile_pct' => $this->analysis->smile_pct,
                'content_feedback' => $this->analysis->content_feedback,
                'voice_feedback' => $this->analysis->voice_feedback,
                'facial_feedback' => $this->analysis->facial_feedback,
            ] : null),
        ];
    }
}
