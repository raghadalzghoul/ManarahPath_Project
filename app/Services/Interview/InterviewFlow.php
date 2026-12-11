<?php

namespace App\Services\Interview;

use App\Jobs\AnalyzeTurnJob;
use App\Jobs\GenerateReportJob;
use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Services\AI\AiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The interview "manager": saves everything, watches the time,
 * decides WHEN to ask the AI, and never lets the interview get stuck.
 */
class InterviewFlow
{
    // A draft decision is reused if it covers at least 85% of the final answer's words...
    private const DRAFT_MIN_COVERAGE = 0.85;

    // ...and its text is at least 90% the same as the beginning of the final answer.
    private const DRAFT_MIN_SIMILARITY = 90;

    // How long the answer may wait for a draft that is still thinking.
    private const DRAFT_WAIT_SECONDS = 3;

    public function __construct(private InterviewerBrain $brain)
    {
    }

    // ==================================================================
    // 1) Before the interview
    // ==================================================================

    /** Write the question plan (AI, or fallback questions if the AI fails). */
    public function prepare(Interview $interview): void
    {
        try {
            $questions = $this->brain->planQuestions($interview)['questions'];
        } catch (AiException $e) {
            Log::warning("Interview #{$interview->id}: AI plan failed, using fallback questions.", [
                'error' => $e->getMessage(),
            ]);

            $questions = collect(config('interview.fallback_questions.'.$interview->language)
                ?? config('interview.fallback_questions.en'))
                ->take((int) config('interview.main_questions') + (int) config('interview.reserve_questions'))
                ->map(fn (string $text) => ['text' => $text, 'focus' => 'general'])
                ->all();
        }

        $interview->forceFill([
            'question_plan' => $questions,
            'status' => Interview::STATUS_READY,
        ])->save();
    }

    // ==================================================================
    // 2) Start
    // ==================================================================

    /** The candidate pressed "Start": the clock starts and we return question 1. */
    public function start(Interview $interview): InterviewTurn
    {
        $firstTurn = DB::transaction(function () use ($interview) {
            $locked = Interview::whereKey($interview->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Interview::STATUS_READY) {
                throw new InterviewFlowException('This interview cannot be started (status: '.$locked->status.').');
            }

            $locked->forceFill([
                'status' => Interview::STATUS_IN_PROGRESS,
                'started_at' => now(),
                'time_limit_seconds' => (int) config('interview.max_seconds'),
            ])->save();

            return $this->askPlanned($locked, planIndex: 0, position: 1);
        });

        $interview->refresh();

        return $firstTurn;
    }

    // ==================================================================
    // 3) While the candidate is silent (pre-decision)
    // ==================================================================

    /**
     * The candidate stopped talking. Maybe they finished, maybe they're thinking.
     * Ask the AI NOW and keep the decision for 2 minutes, so if they really finished
     * the next question is ready instantly.
     */
    public function draft(Interview $interview, InterviewTurn $turn, string $transcript): void
    {
        $transcript = $this->clean($transcript);

        // Only main questions get follow-ups, and only while the question is still open.
        if ($transcript === ''
            || $interview->status !== Interview::STATUS_IN_PROGRESS
            || $turn->isAnswered()
            || ($turn->isFollowUp() && ! $turn->isClarification())) {
            return;
        }

        $key = $this->draftKey($turn);
        $saved = Cache::get($key);

        // Already decided for this text, or for a longer one (a newer draft).
        if ($saved && mb_strlen($saved['text']) >= mb_strlen($transcript)) {
            return;
        }

        // A copy in memory with the draft answer. Nothing is saved to the database.
        $copy = clone $turn;
        $copy->answer_text = $transcript;

        // "Still thinking": if the answer arrives meanwhile, it waits a moment for this decision.
        Cache::put($this->draftPendingKey($turn), true, now()->addSeconds(15));

        try {
            $decision = $this->brain->followUpFor(
                $interview,
                $copy,
                $this->upcomingQuestions($interview, $turn),
                timeout: (int) config('interview.ai.draft_timeout_seconds'),
            );

            // Keep it, unless a newer (longer) draft finished first.
            $latest = Cache::get($key);
            if (! $latest || mb_strlen($latest['text']) < mb_strlen($transcript)) {
                Cache::put($key, ['text' => $transcript, 'decision' => $decision], now()->addMinutes(2));
            }
        } catch (AiException) {
            // No problem: answer() will ask again or skip the follow-up.
        } finally {
            Cache::forget($this->draftPendingKey($turn));
        }
    }

    // ==================================================================
    // 4) The candidate finished an answer
    // ==================================================================

    /**
     * Save the answer and decide what comes next.
     *
     * @return array{next: ?InterviewTurn, ended: bool}
     */
    public function answer(
        Interview $interview,
        InterviewTurn $turn,
        ?string $transcript,
        bool $skipped = false,
        array $clientMeta = [],
    ): array {
        // ---- 1) Save the answer (locked: a double click can't answer twice)
        $turn = DB::transaction(function () use ($interview, $turn, $transcript, $skipped, $clientMeta) {
            $locked = InterviewTurn::whereKey($turn->id)->lockForUpdate()->firstOrFail();
            $interview->refresh();

            if ($interview->status !== Interview::STATUS_IN_PROGRESS) {
                throw new InterviewFlowException('This interview is not running.');
            }

            if ($locked->isAnswered()) {
                throw new InterviewFlowException('This question was already answered.');
            }

            if ($locked->position !== (int) $interview->turns()->max('position')) {
                throw new InterviewFlowException('This is not the current question.');
            }

            $locked->forceFill([
                'answer_text' => $skipped ? null : $this->clean((string) $transcript),
                'answered_at' => now(),
                'meta' => array_merge($locked->meta ?? [], [
                    'skipped' => $skipped,
                    'client' => $clientMeta,
                ]),
            ])->save();

            return $locked;
        });

        // ---- 2) What comes next?
        $startedAt = microtime(true);
        $next = $this->nextStep($interview, $turn, $skipped);
        $decideMs = (int) round((microtime(true) - $startedAt) * 1000);

        // ---- 3) Analyze this answer in the background (while the interview goes on).
        //         Not a skipped one, and not "I didn't understand" (the simpler version gets the real answer).
        if (! $skipped && $next['type'] !== 'clarify') {
            AnalyzeTurnJob::dispatch($turn->analysis()->create(['status' => 'pending']));
        }

        if ($next['type'] === 'end') {
            $this->finish($interview, $next['reason']);

            return ['next' => null, 'ended' => true];
        }

        $position = $turn->position + 1;

        $nextTurn = match ($next['type']) {
            'follow_up', 'clarify' => $this->askFollowUp(
                $interview,
                $next['main_turn'],
                $next['question'],
                $position,
                ['source' => $next['type'] === 'clarify' ? 'clarify' : 'ai'] + $next['meta'] + ['decide_ms' => $decideMs],
            ),
            default => $this->askPlanned($interview, $next['plan_index'], $position, ['decide_ms' => $decideMs]),
        };

        return ['next' => $nextTurn, 'ended' => false];
    }

    // ==================================================================
    // 5) End
    // ==================================================================

    /** $reason: completed | time_up | user_ended | disconnected */
    public function finish(Interview $interview, string $reason): void
    {
        $interview->refresh();

        if ($interview->status !== Interview::STATUS_IN_PROGRESS) {
            return; // already finished
        }

        $interview->forceFill([
            'status' => Interview::STATUS_COMPLETED,
            'ended_at' => now(),
            'duration_seconds' => min(
                $interview->time_limit_seconds,
                (int) $interview->started_at->diffInSeconds(now())
            ),
            'ended_reason' => $reason,
        ])->save();

        // The report: "processing" now, written by the job when the answers are analyzed.
        $interview->report()->updateOrCreate([], ['status' => 'processing', 'summary' => '']);
        GenerateReportJob::dispatch($interview);
    }

    // ==================================================================
    // The rules: what comes next?
    // ==================================================================

    private function nextStep(Interview $interview, InterviewTurn $answered, bool $skipped): array
    {
        $mainTurn = $answered->isFollowUp() ? $answered->followUpTo : $answered;

        // ① Not enough time for another question.
        //    If every main question was already asked, the interview is "completed", not "time_up".
        if ($interview->secondsLeft() < (int) config('interview.wrap_up_seconds')) {
            $allMainAsked = ($mainTurn->plan_index ?? -1) >= (int) config('interview.main_questions') - 1;

            return ['type' => 'end', 'reason' => $allMainAsked ? 'completed' : 'time_up'];
        }

        // ② A main question (or its simpler version) was answered → ask the AI:
        //    did they understand? (clarification) and is one follow-up worth it?
        $canDecide = ! $skipped && (! $answered->isFollowUp() || $answered->isClarification());

        if ($canDecide) {
            $followUps = $mainTurn->followUps()->where('meta->source', '!=', 'clarify')->count();
            $canFollowUp = $followUps < (int) config('interview.max_follow_ups_per_question')
                && $this->hasTimeForFollowUp($interview, $mainTurn);
            // One explanation per question. Requests for help are short, so a long answer skips the AI.
            $canClarify = filled($answered->answer_text)
                && ! $mainTurn->followUps()->where('meta->source', 'clarify')->exists();

            if ($canFollowUp || ($canClarify && $this->isShort($answered))) {
                $decision = $this->followUpDecision($interview, $answered, $mainTurn, $canFollowUp, $canClarify);
                $meta = [
                    'reason' => $decision['reason'],
                    'ai_ms' => $decision['meta']['ms'] ?? null,
                    'from_draft' => $decision['from_draft'] ?? false,
                ];

                if ($canClarify && $decision['clarification']) {
                    return ['type' => 'clarify', 'main_turn' => $mainTurn, 'question' => $decision['clarification'], 'meta' => $meta];
                }

                if ($canFollowUp && $decision['follow_up']) {
                    return ['type' => 'follow_up', 'main_turn' => $mainTurn, 'question' => $decision['follow_up'], 'meta' => $meta];
                }
            }
        }

        // ③ The next question from the plan (no AI = instant).
        //    Reserve questions are asked only if the interview is still too short.
        $nextIndex = ($mainTurn->plan_index ?? -1) + 1;
        $isMain = $nextIndex < (int) config('interview.main_questions');
        $tooShort = $interview->elapsedSeconds() < (int) config('interview.min_seconds');

        if (isset($interview->question_plan[$nextIndex]) && ($isMain || $tooShort)) {
            return ['type' => 'planned', 'plan_index' => $nextIndex];
        }

        // ④ Plan finished.
        return ['type' => 'end', 'reason' => 'completed'];
    }

    /**
     * Use the pre-decision if it covers this answer, otherwise ask the AI now.
     * $turn = the turn that was answered (the main question, or its simpler version).
     */
    private function followUpDecision(
        Interview $interview,
        InterviewTurn $turn,
        InterviewTurn $mainTurn,
        bool $allowFollowUp,
        bool $allowClarification,
    ): array {
        // The candidate pressed "I'm done" right after a pause: the draft may still be thinking. Wait a little.
        $waitUntil = microtime(true) + self::DRAFT_WAIT_SECONDS;
        while (Cache::has($this->draftPendingKey($turn)) && microtime(true) < $waitUntil) {
            usleep(100_000);
        }

        $saved = Cache::pull($this->draftKey($turn));

        if ($saved && $this->draftCovers($saved['text'], $this->clean((string) $turn->answer_text))) {
            return $saved['decision'] + ['from_draft' => true];
        }

        try {
            return $this->brain->followUpFor(
                $interview,
                $turn,
                $this->upcomingQuestions($interview, $mainTurn),
                allowFollowUp: $allowFollowUp,
                allowClarification: $allowClarification,
            );
        } catch (AiException $e) {
            Log::warning("Interview #{$interview->id}: follow-up skipped (AI failed).", [
                'error' => $e->getMessage(),
            ]);

            return ['follow_up' => null, 'clarification' => null, 'reason' => 'ai_failed', 'meta' => []];
        }
    }

    // ==================================================================
    // Creating the next question
    // ==================================================================

    private function askPlanned(Interview $interview, int $planIndex, int $position, array $meta = []): InterviewTurn
    {
        return $interview->turns()->create([
            'position' => $position,
            'plan_index' => $planIndex,
            'question_text' => $interview->question_plan[$planIndex]['text'],
            'asked_at' => now(),
            'meta' => ['source' => 'plan'] + $meta,
        ]);
    }

    private function askFollowUp(Interview $interview, InterviewTurn $mainTurn, string $question, int $position, array $meta): InterviewTurn
    {
        return $interview->turns()->create([
            'position' => $position,
            'follow_up_to_id' => $mainTurn->id,
            'question_text' => $question,
            'asked_at' => now(),
            'meta' => $meta + ['source' => 'ai'], // "ai" (follow-up) or "clarify" (simpler version)
        ]);
    }

    // ==================================================================
    // Small helpers
    // ==================================================================


    /** The MAIN questions still to come (reserve ones may never be asked, so they are left out). */
    private function upcomingQuestions(Interview $interview, InterviewTurn $mainTurn): array
    {
        $nextIndex = ($mainTurn->plan_index ?? -1) + 1;

        return collect($interview->question_plan ?? [])
            ->slice($nextIndex, max(0, (int) config('interview.main_questions') - $nextIndex))
            ->pluck('text')
            ->values()
            ->all();
    }



    /** Same text = same fingerprint, even with extra spaces or new lines. */


    
    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Is there time for a follow-up? Only if the time left (minus the wrap-up) still fits
     * the main questions to come: covering every topic matters more than going deeper.
     */
    private function hasTimeForFollowUp(Interview $interview, InterviewTurn $mainTurn): bool
    {
        $mainLeft = max(0, (int) config('interview.main_questions') - 1 - ($mainTurn->plan_index ?? 0));
        $needed = $mainLeft * (int) config('interview.seconds_per_question') + (int) config('interview.wrap_up_seconds');

        return $interview->secondsLeft() >= $needed;
    }

    /** "What do you mean?" is short; a real answer is usually longer. */
    private function isShort(InterviewTurn $turn): bool
    {
        return count(preg_split('/\s+/u', trim((string) $turn->answer_text))) <= 30;
    }

    /** One pre-decision per question: { text, decision }. */
    private function draftKey(InterviewTurn $turn): string
    {
        return 'interview-draft:'.$turn->id;
    }

    private function draftPendingKey(InterviewTurn $turn): string
    {
        return 'interview-draft-pending:'.$turn->id;
    }

    /**
     * Is the draft (almost) the final answer? A few extra words at the end don't change
     * the follow-up decision, and the live text may still change its last words.
     */
    private function draftCovers(string $draft, string $final): bool
    {
        if ($draft === $final) {
            return true;
        }

        $draftWords = count(preg_split('/\s+/u', $draft));
        $finalWords = count(preg_split('/\s+/u', $final));

        if ($draftWords < self::DRAFT_MIN_COVERAGE * $finalWords) {
            return false; // they said a lot more after the draft
        }

        // The beginnings must match.
        similar_text($draft, mb_substr($final, 0, mb_strlen($draft)), $percent);

        return $percent >= self::DRAFT_MIN_SIMILARITY;
    }
}