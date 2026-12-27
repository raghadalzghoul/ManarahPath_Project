<?php

namespace App\Services\Interview;

use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * The interviewer's brain. It only THINKS (asks the AI); it does not save anything.
 * The rules about time and limits live in InterviewFlow.
 */
class InterviewerBrain
{
    // The question levels, from easiest to hardest.
    private const LEVELS = ['entry' => 0, 'junior' => 1, 'mid' => 2, 'senior' => 3];

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * Before the interview: write the main questions.
     *
     * @return array{questions: array<int, array{text: string, focus: string}>, meta: array}
     *
     * @throws AiException
     */
    public function planQuestions(Interview $interview): array
    {
        $main = (int) config('interview.main_questions');
        $reserve = (int) config('interview.reserve_questions');
        $count = $main + $reserve;
        $target = $this->targetLevel($interview);
        $note = null;

        // The AI labels the level of every question. If a main question is above the job's
        // level, we ask ONCE more (a proof, not blind trust).
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $plan = $this->writePlan($interview, $main, $reserve, $note);

            $tooHard = collect($plan['questions'])
                ->take($main)
                ->filter(fn ($question) => self::LEVELS[$question['level']] > self::LEVELS[$target]);

            if ($tooHard->isEmpty()) {
                break;
            }

            $note = 'Your previous questions were above the expected level ('.$target.'): '
                .$tooHard->pluck('text')->implode(' | ')
                .'. Write ALL questions at the "'.$target.'" level or below.';
        }

        // Still some hard ones after the second try: drop them if enough questions remain.
        $fitting = collect($plan['questions'])
            ->filter(fn ($question) => self::LEVELS[$question['level']] <= self::LEVELS[$target])
            ->values();

        $questions = ($fitting->count() >= $main ? $fitting : collect($plan['questions']))
            ->take($count)
            ->values()
            ->all();

        if (count($questions) < 3) {
            throw new AiException('The AI returned too few questions.');
        }

        return ['questions' => $questions, 'meta' => $plan['meta'] + ['attempts' => min($attempt, 2)]];
    }

    /** @throws AiException */
    private function writePlan(Interview $interview, int $main, int $reserve, ?string $note): array
    {
        $result = $this->ai->json('question_plan', [
            'type' => 'object',
            'properties' => [
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => ['type' => 'string'],   // the question, as it will be spoken
                            'focus' => ['type' => 'string'],  // what it checks, e.g. "REST API design"
                            'level' => ['type' => 'string', 'enum' => array_keys(self::LEVELS)],
                        ],
                        'required' => ['text', 'focus', 'level'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['questions'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => $this->rules($interview)],
            ['role' => 'user', 'content' => $this->context($interview)],
            ['role' => 'user', 'content' => $this->planTask($interview, $main, $reserve)
                .($note ? "\n\nIMPORTANT: {$note}" : '')],
        ], [
            'effort' => 'low', // a little thinking = better questions (nobody is waiting yet)
            'max_tokens' => 1500,
            'timeout' => config('interview.ai.plan_timeout_seconds'),
            'cache_key' => "interview-{$interview->id}",
        ]);

        $questions = collect($result['data']['questions'] ?? [])
            ->filter(fn ($question) => filled($question['text'] ?? null))
            ->map(fn ($question) => [
                'text' => trim($question['text']),
                'focus' => trim($question['focus'] ?? ''),
                'level' => isset(self::LEVELS[$question['level'] ?? '']) ? $question['level'] : 'junior',
            ])
            ->values()
            ->all();

        return ['questions' => $questions, 'meta' => $result['meta']];
    }

    /** The level the questions must match: the job's level (from the scope check), "junior" by default. */
    private function targetLevel(Interview $interview): string
    {
        $level = $interview->job_snapshot['scope']['level'] ?? 'junior';

        return isset(self::LEVELS[$level]) ? $level : 'junior';
    }

    /**
     * After a question is answered:
     *   - the candidate didn't understand → the same question, explained more simply (clarification)
     *   - an answer → ask ONE follow-up, or move on?
     *
     * @return array{follow_up: ?string, clarification: ?string, reason: string, meta: array}
     *
     * @throws AiException
     */
    public function followUpFor(
        Interview $interview,
        InterviewTurn $mainTurn,
        array $upcoming = [],
        ?int $timeout = null,
        bool $allowFollowUp = true,
        bool $allowClarification = true,
    ): array {
        $result = $this->ai->json('follow_up_decision', [
            'type' => 'object',
            'properties' => [
                // Written FIRST, so the AI thinks before it decides (it writes left to right).
                'reason' => ['type' => 'string'],   // short, for us (saved in meta), never shown
                'kind' => ['type' => 'string', 'enum' => ['answer', 'clarification']],
                'ask_follow_up' => ['type' => 'boolean'],
                'question' => ['type' => 'string'], // the follow-up or the clarification, or ""
            ],
            'required' => ['reason', 'kind', 'ask_follow_up', 'question'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => $this->rules($interview)],
            ['role' => 'user', 'content' => $this->context($interview)],
            ['role' => 'user', 'content' => $this->followUpTask($mainTurn, $upcoming, $allowFollowUp, $allowClarification)],
        ], [
            'effort' => 'none', // speed: the candidate is waiting
            'max_tokens' => 250,
            'timeout' => $timeout ?? config('interview.ai.decide_timeout_seconds'),
            'cache_key' => "interview-{$interview->id}",
        ]);

        $data = $result['data'];
        $question = trim($data['question'] ?? '');
        $isClarification = ($data['kind'] ?? 'answer') === 'clarification';

        return [
            'clarification' => $isClarification && $allowClarification && $question !== '' ? $question : null,
            'follow_up' => ! $isClarification && $allowFollowUp && ($data['ask_follow_up'] ?? false) && $question !== ''
                ? $question
                : null,
            'reason' => $data['reason'] ?? '',
            'meta' => $result['meta'],
        ];
    }

    // ------------------------------------------------------------------
    // The 3 parts of every message
    // ------------------------------------------------------------------

    /** ① Who the AI is and how it must talk. Same text for the whole interview. */
    private function rules(Interview $interview): string
    {
        $language = $interview->language === 'ar'
            ? 'Write in clear, simple Modern Standard Arabic that a Jordanian candidate understands easily. '
                .'Keep ALL technical terms in English exactly as developers say them (API, frontend, backend, '
                .'database, server, component, React, Laravel, Git...): never translate them into Arabic.'
            : 'Write in plain, simple English.';

        $type = match ($interview->interview_type) {
            'technical' => 'This is a TECHNICAL interview: focus on skills, tools and problem solving from the job requirements.',
            'behavioral' => 'This is a BEHAVIORAL interview: focus on teamwork, challenges, communication and real past situations.',
            default => 'This is a MIXED interview: combine technical questions and behavioral questions.',
        };

        $audience = config('manarah.audience.description');

        return <<<TXT
        You are a friendly, professional job interviewer on ManaraPath, a career practice platform
        made ONLY for {$audience}.
        {$type}
        {$language}

        Your questions are READ ALOUD by a voice, so:
        - Ask ONE question at a time, at most 30 words.
        - Natural spoken style. No lists, no markdown, no emojis, no numbering.
        - Do not repeat or summarize the candidate's answer back to them.

        {$interview->user->genderForAi()}

        Never ask about age, religion, marital status, nationality, health, or other personal topics.
        Never mention scores or evaluate the candidate out loud.
        TXT;
    }

    /** ② The job, the candidate and the CV. Same text for the whole interview (cache-friendly). */
    private function context(Interview $interview): string
    {
        $job = $interview->job_snapshot ?? [];
        $resume = $this->resumeText($interview);

        return implode("\n", [
            '# JOB',
            'Title: '.($job['title'] ?? 'Not specified'),
            'Company: '.($job['company_name'] ?? 'Not specified'),
            'Level: '.($job['level'] ?? 'Not specified'),
            'Expected level (checked): '.$this->targetLevel($interview),
            'Description: '.Str::limit($job['description'] ?? '', 2000),
            'Requirements: '.Str::limit($job['requirements'] ?? '', 2000),
            '',
            '# CANDIDATE',
            'Years of experience: '.($interview->experience_years ?? 'Not specified'),
            '',
            '# CANDIDATE CV',
            $resume ? Str::limit($resume, 6000) : 'No CV provided.',
            ...$this->fitContext($job['fit'] ?? null),
        ]);
    }

    /** What Job-Fit found when it compared this CV with this job (only when the interview comes from Job-Fit). */
    private function fitContext(?array $fit): array
    {
        if (! $fit) {
            return [];
        }

        return [
            '',
            '# JOB-FIT (this CV compared with this job)',
            'Match: '.($fit['match_score'] ?? '?').'%',
            'Strengths (shown in the CV): '.(implode('; ', $fit['strengths'] ?? []) ?: 'none'),
            'Gaps (missing or partly shown): '.(implode('; ', $fit['gaps'] ?? []) ?: 'none'),
        ];
    }

    /** ③a The task: write the plan (main questions first, then reserve ones). */
    private function planTask(Interview $interview, int $main, int $reserve): string
    {
        $count = $main + $reserve;

        // Without a CV the AI must not invent the candidate's projects, employers or skills.
        $middle = $this->resumeText($interview)
            ? '- Middle questions: based on the job requirements and the CV (mention their real projects or skills from the CV).'
            : "- Middle questions: based on the job requirements only. There is NO CV: never assume or invent anything\n"
                ."  about the candidate's projects, employers or skills. Ask open questions instead\n"
                .'  (for example: "Tell me about your experience with ...").';

        return <<<TXT
        Write exactly {$count} interview questions for this candidate and this job, in this order:

        A) {$main} MAIN questions (always asked):
        - Question 1: a short warm-up (introduce yourself / your background).
        {$middle}
        - Question {$main}: motivation for this job or company.

        B) Then {$reserve} EXTRA questions (asked only if time remains):
        - Deeper questions about important job requirements that the main questions did not cover.
        - They must not repeat any main question.

        {$this->fitTask($interview)}
        LEVEL: every question must match the job's expected level ({$this->targetLevel($interview)}).
        - entry / junior: fundamentals, their projects (graduation project, internship, bootcamp),
          how they learn and how they solve problems. No large-scale system design, no team leadership,
          no "in your years of experience".
        - mid / senior: the real expectations of the job, asked fairly: the candidate may be a fresh
          graduate aiming high, so ask how they WOULD do it, not only what they did.
        Within the level, adjust to the candidate's years of experience if given.

        Each question must be different and must be answerable in about one minute.
        For each question, also give a short "focus" (what it checks), in English,
        and its "level" (entry, junior, mid or senior): be honest, it is checked.
        TXT;
    }

    /** With a Job-Fit result: go deeper on a strength, and check one important gap fairly. */
    private function fitTask(Interview $interview): string
    {
        if (empty($interview->job_snapshot['fit'])) {
            return '';
        }

        return <<<TXT
        JOB-FIT: there is a JOB-FIT section above. Use it:
        - One main question goes deeper into one of the STRENGTHS (how they really built or used it).
        - One question (main or extra) checks the most important GAP, fairly and kindly: ask how they would
          approach it, what related experience they have, or how they would learn it quickly. Never say or
          suggest that their CV is missing it, and never make them feel judged.

        TXT;
    }

    /** The CV as text: a built/enhanced version (JSON) first, otherwise the uploaded file's text. NULL = no CV. */
    private function resumeText(Interview $interview): ?string
    {
        if ($interview->resumeVersion?->content) {
            return json_encode($interview->resumeVersion->content, JSON_UNESCAPED_UNICODE);
        }

        return filled($interview->resume?->extracted_text) ? $interview->resume->extracted_text : null;
    }

    /** ③b The task: decide on a follow-up. */
    private function followUpTask(
        InterviewTurn $mainTurn,
        array $upcoming = [],
        bool $allowFollowUp = true,
        bool $allowClarification = true,
    ): string {
        $answer = filled($mainTurn->answer_text) ? $mainTurn->answer_text : '(no answer)';

        $clarify = $allowClarification
            ? 'If yes: kind = "clarification", ask_follow_up = false, and "question" = the SAME question again in'
                ."\n".'simpler words: say exactly what you want to hear and give a tiny example. Up to 45 words, spoken style.'
                ."\n".'Do NOT ask a different question, and do NOT say the candidate failed.'
            : 'You already explained this question once: treat whatever they said as their answer (kind = "answer").';

        $followUpRule = $allowFollowUp
            ? ''
            : 'There is NO time left for a follow-up: ask_follow_up = false and question = "".';

        // The AI has no memory of the plan it wrote, so we remind it of the coming questions.
        $next = $upcoming
            ? "UPCOMING PLANNED QUESTIONS (will be asked later):\n- ".implode("\n- ", $upcoming)."\n"
                .'Do NOT ask a follow-up about anything these questions will cover.'
            : 'This is the last main question.';

             return <<<TXT
        The candidate just answered a main question.

        QUESTION: {$mainTurn->question_text}
        ANSWER: {$answer}

        {$next}

        STEP 1: did the candidate ask for help INSTEAD of answering?
        (They asked what the question means, asked you to repeat or explain, asked "do you want more?",
        or said they did not understand, in any language: "what do you mean?", "ما فهمت", "شو قصدك", "بدك تعرف أكتر؟")
        {$clarify}

        STEP 2 (only if it is an answer): kind = "answer".
        First, in "reason", write ONE short sentence: what is missing from the answer,
        and whether an upcoming question already covers it. Then decide.
        {$followUpRule}

        Ask a follow-up ONLY if BOTH are true:
        1. The answer is vague, or misses an example, a result, or their own role,
           or they mentioned something interesting worth one deeper question.
        2. That topic is NOT covered by any upcoming planned question.

        If an upcoming question already covers what is missing: ask_follow_up = false
        (it will be asked soon anyway, and repeating it feels unnatural).
        Do NOT ask a follow-up if the answer is complete, empty, or off-topic.
        The follow-up must be about what they actually said.
        If no follow-up: ask_follow_up = false and question = "".
        TXT;
    }
}