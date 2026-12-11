<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\Concerns\FormatsDates;
use App\Models\InterviewTurn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The report page: scores, the coach's summary and advice, and every answer with its feedback.
 * (Wraps an Interview loaded with report + turns.analysis.)
 */
class InterviewReportResource extends JsonResource
{
    use FormatsDates;

    public function toArray(Request $request): array
    {
        $report = $this->report;
        $ready = $report?->status === 'ready';

        return [
            'status' => $report?->status ?? 'processing', // processing, ready, failed

            'interview' => [
                'id' => $this->id,
                'job' => [
                    'title' => $this->job_snapshot['title'] ?? null,
                    'company_name' => $this->job_snapshot['company_name'] ?? null,
                ],
                'language' => $this->language,
                'interview_type' => $this->interview_type,
                'duration_seconds' => $this->duration_seconds,
                'ended_reason' => $this->ended_reason,
                'started_at' => $this->dateTime($this->started_at),
            ],

            'scores' => $ready ? [
                'overall' => $report->overall_score,
                'content' => $report->content_score,
                'language' => $report->language_score,
                'voice' => $report->voice_score,
                'face' => $report->facial_score,
            ] : null,

            'summary' => $ready ? $report->summary : null,
            'strengths' => $ready ? $report->strengths : [],
            'improvement_areas' => $ready ? $report->improvement_areas : [],
            'practice_actions' => $ready ? $report->practice_actions : [],
            'numbers' => $ready ? ($report->ai_meta['numbers'] ?? null) : null,

            'answers' => $this->turns
                ->filter(fn (InterviewTurn $turn) => $turn->isAnswered())
                ->map(fn (InterviewTurn $turn) => $this->answer($turn))
                ->values(),
        ];
    }

    private function answer(InterviewTurn $turn): array
    {
        $analysis = $turn->analysis?->status === 'ready' ? $turn->analysis : null;

        return [
            'id' => $turn->id,
            'position' => $turn->position,
            'kind' => match (true) {
                $turn->isClarification() => 'clarification',
                $turn->isFollowUp() => 'follow_up',
                default => 'main',
            },
            'question_text' => $turn->question_text,
            'answer_text' => $turn->answer_text,
            'skipped' => (bool) ($turn->meta['skipped'] ?? false),

            'analysis' => $analysis ? [
                'overall' => $analysis->overall_score,
                'is_reliable' => $analysis->is_reliable,
                'content' => ['score' => $analysis->content_score] + ($analysis->content_feedback ?? []),
                'language' => ['score' => $analysis->language_score] + ($analysis->language_feedback ?? []),
                'voice' => [
                    'score' => $analysis->voice_score,
                    'pace_wpm' => $analysis->speech_pace_wpm,
                    'filler_words' => $analysis->filler_word_count,
                    'fillers_per_minute' => $analysis->voice_feedback['fillers_per_minute'] ?? null,
                    'longest_pause_ms' => $analysis->longest_pause_ms,
                    'first_word_ms' => $analysis->voice_feedback['first_word_ms'] ?? null,
                    'pitch_variation_score' => $analysis->pitch_variation_score,
                    'volume_steadiness_score' => $analysis->volume_steadiness_score,
                ],
                'face' => [
                    'score' => $analysis->facial_score,
                    'eye_contact_pct' => $analysis->eye_contact_pct,
                    'smile_pct' => $analysis->smile_pct,
                    'head_movement_score' => $analysis->head_movement_score,
                    'look_away_count' => $analysis->facial_feedback['look_away_count'] ?? null,
                ],
            ] : null,
        ];
    }
}
