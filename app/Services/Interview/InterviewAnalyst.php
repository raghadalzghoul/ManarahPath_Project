<?php

namespace App\Services\Interview;

use App\Models\Interview;
use App\Models\InterviewTurn;
use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * The interview coach (AI): judges the CONTENT and the LANGUAGE of each answer,
 * then writes the final report. The voice and face numbers come from AnswerMetrics.
 */
class InterviewAnalyst
{
    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @return array{content: array, language: array, meta: array}
     *
     * @throws AiException
     */
    public function analyzeAnswer(Interview $interview, InterviewTurn $turn): array
    {
        $listOfText = ['type' => 'array', 'items' => ['type' => 'string']];

        $result = $this->ai->json('answer_analysis', [
            'type' => 'object',
            'properties' => [
                'content' => [
                    'type' => 'object',
                    'properties' => [
                        'score' => ['type' => 'integer'],
                        'on_topic' => ['type' => 'string', 'enum' => ['yes', 'partly', 'no']],
                        'has_example' => ['type' => 'boolean'],
                        'strengths' => $listOfText,
                        'improvements' => $listOfText,
                        'better_answer' => ['type' => 'string'],
                    ],
                    'required' => ['score', 'on_topic', 'has_example', 'strengths', 'improvements', 'better_answer'],
                    'additionalProperties' => false,
                ],
                'language' => [
                    'type' => 'object',
                    'properties' => [
                        'score' => ['type' => 'integer'],
                        'grammar' => ['type' => 'string'],
                        'vocabulary' => ['type' => 'string'],
                        'fluency' => ['type' => 'string'],
                        'corrections' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'said' => ['type' => 'string'],
                                    'better' => ['type' => 'string'],
                                ],
                                'required' => ['said', 'better'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['score', 'grammar', 'vocabulary', 'fluency', 'corrections'],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['content', 'language'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => $this->coachRules($interview)],
            ['role' => 'user', 'content' => $this->jobContext($interview)],
            ['role' => 'user', 'content' => $this->answerTask($interview, $turn)],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 1500,
            'timeout' => config('interview.analysis.timeout_seconds'),
            'cache_key' => "interview-analysis-{$interview->id}",
        ]);

        $data = $result['data'];
        $clamp = fn ($score) => max(0, min(100, (int) $score));

        $data['content']['score'] = $clamp($data['content']['score'] ?? 0);
        $data['language']['score'] = $clamp($data['language']['score'] ?? 0);
        $data['content']['strengths'] = array_slice($data['content']['strengths'] ?? [], 0, 3);
        $data['content']['improvements'] = array_slice($data['content']['improvements'] ?? [], 0, 3);
        $data['language']['corrections'] = array_slice($data['language']['corrections'] ?? [], 0, 3);

        return ['content' => $data['content'], 'language' => $data['language'], 'meta' => $result['meta']];
    }

    /**
     * The final report, from every answer's analysis and the scores.
     *
     * @param  array  $answers  [{question, kind, content_score, language_score, strengths, improvements, ...}]
     * @param  array  $scores  {overall, content, language, voice, face}
     * @param  array  $numbers  averages: pace, fillers per minute, eye contact...
     * @return array{summary: string, strengths: array, improvement_areas: array, practice_actions: array, meta: array}
     *
     * @throws AiException
     */
    public function writeReport(Interview $interview, array $answers, array $scores, array $numbers): array
    {
        $result = $this->ai->json('interview_report', [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
                'improvement_areas' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['title' => ['type' => 'string'], 'detail' => ['type' => 'string']],
                        'required' => ['title', 'detail'],
                        'additionalProperties' => false,
                    ],
                ],
                'practice_actions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['action' => ['type' => 'string'], 'why' => ['type' => 'string']],
                        'required' => ['action', 'why'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['summary', 'strengths', 'improvement_areas', 'practice_actions'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => $this->coachRules($interview)],
            ['role' => 'user', 'content' => $this->jobContext($interview)],
            ['role' => 'user', 'content' => "THE INTERVIEW\n"
                .json_encode(['scores' => $scores, 'numbers' => $numbers, 'answers' => $answers], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                ."\n\n".$this->reportTask()],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 1500,
            'timeout' => config('interview.analysis.timeout_seconds'),
            'cache_key' => "interview-analysis-{$interview->id}",
        ]);

        $data = $result['data'];

        return [
            'summary' => trim($data['summary'] ?? ''),
            'strengths' => array_slice($data['strengths'] ?? [], 0, 3),
            'improvement_areas' => array_slice($data['improvement_areas'] ?? [], 0, 3),
            'practice_actions' => array_slice($data['practice_actions'] ?? [], 0, 3),
            'meta' => $result['meta'],
        ];
    }

    // ------------------------------------------------------------------

    /** Who the coach is (same text for every call of this interview: cache-friendly). */
    private function coachRules(Interview $interview): string
    {
        $audience = config('manarah.audience.description');
        $language = $interview->language === 'ar' ? 'Arabic' : 'English';
        $writeIn = $interview->language === 'ar'
            ? 'Write all feedback in simple Modern Standard Arabic, keeping technical terms in English (API, React, database...).'
            : 'Write all feedback in simple English.';

        return <<<TXT
        You are a kind but honest interview coach on ManaraPath, a platform ONLY for {$audience}.
        You review a short VOICE mock interview held in {$language}.

        - The answers are speech transcripts: ignore transcription errors and hesitation sounds
          ("uh", "um", "آآآ", "يعني"): they are measured separately.
        - In Arabic interviews, English IT terms and mixing English words are normal and correct.
        - Judge against what a strong FRESH GRADUATE would say for this job level, not a senior.
        - Scores 0-100: 40 = weak, 60 = acceptable, 75 = good, 90 = excellent. Be consistent.
        - Be specific to what they actually said. Never invent things they didn't say.
        - {$interview->user->genderForAi()}
        {$writeIn}
        TXT;
    }

    private function jobContext(Interview $interview): string
    {
        $job = $interview->job_snapshot ?? [];

        return implode("\n", [
            '# JOB',
            'Title: '.($job['title'] ?? 'Not specified'),
            'Expected level: '.($job['scope']['level'] ?? 'junior'),
            'Requirements: '.Str::limit((string) ($job['requirements'] ?? ''), 1500),
            'Interview type: '.$interview->interview_type,
        ]);
    }

    private function answerTask(Interview $interview, InterviewTurn $turn): string
    {
        $language = $interview->language === 'ar' ? 'Arabic' : 'English';

        $question = $turn->isClarification()
            ? "{$turn->question_text}\n(This is the simpler version of the original question, after the candidate asked for help.)"
            : $turn->question_text;

        return <<<TXT
        QUESTION: {$question}
        ANSWER: {$turn->answer_text}

        CONTENT: did they answer the question? Is there a real example (their project, internship,
        a situation)? Is it clear and well organized (for behavioral questions: situation, task, action, result)?
        - score, on_topic, has_example
        - strengths: up to 3 short points (what was good)
        - improvements: up to 3 short, practical points (what to add or change)
        - better_answer: how a strong fresh graduate could answer THIS question, up to 90 words,
          spoken style, in the interview language, based on what they said (don't invent big achievements).

        LANGUAGE: how well they speak {$language} in a professional interview.
        - grammar, vocabulary, fluency: one short sentence each
        - corrections: up to 3 of THEIR real phrases with a better version (only real mistakes; [] if none)
        - score
        TXT;
    }

    private function reportTask(): string
    {
        return <<<TXT
        Write the final report for the candidate:
        - summary: 3-4 sentences, encouraging and honest: how the interview went overall.
        - strengths: the 3 most important strengths (short).
        - improvement_areas: the 3 most important things to improve, each with a title and one practical sentence.
          Use the numbers too (speaking pace, filler words, eye contact) when they matter.
        - practice_actions: 3 concrete things to practice before the next interview, each with why.
        TXT;
    }
}
