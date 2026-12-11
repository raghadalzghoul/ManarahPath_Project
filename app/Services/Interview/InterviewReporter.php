<?php

namespace App\Services\Interview;

use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Models\TurnAnalysis;
use Illuminate\Support\Collection;

/**
 * Puts the analysis together:
 *   analyzeTurn()  → one answer: numbers (AnswerMetrics) + content & language (InterviewAnalyst)
 *   buildReport()  → the whole interview: average scores + the AI's summary and advice
 */
class InterviewReporter
{
    public function __construct(
        private AnswerMetrics $metrics,
        private InterviewAnalyst $analyst,
    ) {
    }

    /** @throws \App\Services\AI\AiException */
    public function analyzeTurn(TurnAnalysis $analysis): void
    {
        $turn = $analysis->interviewTurn;
        $interview = $turn->interview;

        $numbers = $this->metrics->forTurn($turn);
        $ai = $this->analyst->analyzeAnswer($interview, $turn);

        $analysis->forceFill($numbers + [
            'status' => 'ready',
            'content_score' => $ai['content']['score'],
            'content_feedback' => $ai['content'],
            'language_score' => $ai['language']['score'],
            'language_feedback' => $ai['language'],
            'overall_score' => $this->overall(
                $ai['content']['score'],
                $ai['language']['score'],
                $numbers['voice_score'],
                $numbers['facial_score'],
            ),
            'ai_meta' => $ai['meta'],
        ])->save();
    }

    /** @throws \App\Services\AI\AiException */
    public function buildReport(Interview $interview): void
    {
        $turns = $interview->turns()
            ->with('analysis')
            ->orderBy('position')
            ->get()
            ->filter(fn (InterviewTurn $turn) => $turn->analysis?->status === 'ready');

        $analyses = $turns->pluck('analysis');
        // Voice and face are judged only on answers long enough to measure.
        $measurable = $analyses->where('is_reliable', true);
        $measurable = $measurable->isEmpty() ? $analyses : $measurable;

        $scores = [
            'content' => $this->average($analyses, 'content_score'),
            'language' => $this->average($analyses, 'language_score'),
            'voice' => $this->average($measurable, 'voice_score'),
            'face' => $this->average($measurable, 'facial_score'),
        ];
        $scores['overall'] = $this->overall($scores['content'], $scores['language'], $scores['voice'], $scores['face']);

        $numbers = [
            'speaking_pace_wpm' => $this->average($measurable, 'speech_pace_wpm'),
            'filler_words_total' => (int) $analyses->sum('filler_word_count'),
            'eye_contact_pct' => $this->average($measurable, 'eye_contact_pct'),
            'smile_pct' => $this->average($measurable, 'smile_pct'),
            'answered_questions' => $turns->count(),
            'ended_reason' => $interview->ended_reason,
        ];

        $answers = $turns->map(fn (InterviewTurn $turn) => [
            'question' => $turn->question_text,
            'kind' => $turn->isClarification() ? 'clarification' : ($turn->isFollowUp() ? 'follow_up' : 'main'),
            'content_score' => $turn->analysis->content_score,
            'language_score' => $turn->analysis->language_score,
            'strengths' => $turn->analysis->content_feedback['strengths'] ?? [],
            'improvements' => $turn->analysis->content_feedback['improvements'] ?? [],
            'language' => $turn->analysis->language_feedback['fluency'] ?? null,
        ])->values()->all();

        $written = $this->analyst->writeReport($interview, $answers, $scores, $numbers);

        $interview->report()->updateOrCreate([], [
            'status' => 'ready',
            'overall_score' => $scores['overall'],
            'content_score' => $scores['content'],
            'language_score' => $scores['language'],
            'voice_score' => $scores['voice'],
            'facial_score' => $scores['face'],
            'summary' => $written['summary'],
            'strengths' => $written['strengths'],
            'improvement_areas' => $written['improvement_areas'],
            'practice_actions' => $written['practice_actions'],
            'ai_meta' => $written['meta'] + ['numbers' => $numbers],
        ]);
    }

    /** One score from the four parts (config: interview.analysis.weights). Missing parts are skipped. */
    public function overall(?int $content, ?int $language, ?int $voice, ?int $face): ?int
    {
        $weights = config('interview.analysis.weights');

        return $this->metrics->weighted([
            [$content, $weights['content']],
            [$language, $weights['language']],
            [$voice, $weights['voice']],
            [$face, $weights['face']],
        ]);
    }

    private function average(Collection $analyses, string $column): ?int
    {
        $values = $analyses->pluck($column)->filter(fn ($value) => $value !== null);

        return $values->isEmpty() ? null : (int) round($values->avg());
    }
}
