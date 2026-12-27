<?php

namespace App\Services\Resume;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * The CV reviewer (AI): a general review of a fresh IT graduate's CV (not tied to a job).
 */
class ResumeAnalyst
{
    public const SECTIONS = ['contact', 'summary', 'education', 'experience', 'projects', 'skills', 'certifications', 'other'];

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @param  array  $checks  the results of ResumeChecks (the AI uses them, it doesn't repeat them)
     * @return array{data: array, meta: array}
     *
     * @throws AiException
     */
    public function review(string $text, array $checks): array
    {
        $audience = config('manarah.audience.description');
        // The AI doesn't know today's date: without it, recent dates look like "the future".
        $today = now()->format('F Y');
        $failed = collect($checks)->where('passed', false)->pluck('label')->implode(', ') ?: 'none';
        $listOfText = ['type' => 'array', 'items' => ['type' => 'string']];

        $result = $this->ai->json('resume_review', [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'overall_score' => ['type' => 'integer'],
                'strengths' => $listOfText,
                'weaknesses' => $listOfText,
                'sections' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'section' => ['type' => 'string', 'enum' => self::SECTIONS],
                            'present' => ['type' => 'boolean'],
                            'score' => ['type' => 'integer'],
                            'feedback' => ['type' => 'string'],
                            'suggestions' => $listOfText,
                        ],
                        'required' => ['section', 'present', 'score', 'feedback', 'suggestions'],
                        'additionalProperties' => false,
                    ],
                ],
                'recommendations' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'priority' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                            'title' => ['type' => 'string'],
                            'detail' => ['type' => 'string'],
                        ],
                        'required' => ['priority', 'title', 'detail'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['summary', 'overall_score', 'strengths', 'weaknesses', 'sections', 'recommendations'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You are an experienced IT recruiter reviewing CVs on ManaraPath, a platform ONLY for {$audience}.
            Judge the CV for entry-level / junior IT jobs: projects, internships, skills and GitHub matter most;
            years of experience are NOT expected.

            Today is {$today}. Dates up to this month are in the past, not the future.
            If the text ends with "LINKS IN THE FILE", those are real clickable links the candidate hid behind words
            like "GitHub" or "Live demo". Treat them as present: never say a project or profile link is missing when it is listed there.

            Rules:
            - Be specific: refer to what is actually written (project names, skills, wording). Never invent anything.
            - Be honest but encouraging. Write in simple English.
            - Scores 0-100: 40 = weak, 60 = acceptable, 75 = good, 90 = excellent.
            - The text was extracted from a PDF/DOCX: ignore small extraction glitches.
            TXT],
            ['role' => 'user', 'content' => "CV TEXT:\n".Str::limit($text, 12000)],
            ['role' => 'user', 'content' => <<<TXT
            Automatic checks already found these problems (don't just repeat them; use them in your advice): {$failed}.

            Write:
            - summary: 2-3 sentences, how this CV looks to a recruiter.
            - overall_score.
            - strengths and weaknesses: up to 4 each, one short sentence each.
            - sections: one item for EACH of: contact, summary, education, experience, projects, skills, certifications.
              present (is it in the CV?), score, one sentence of feedback, and up to 3 concrete suggestions
              (e.g. "Add the result of your graduation project: users, speed, grade").
            - recommendations: the 5 most useful changes, most important first, with priority high / medium / low.
            TXT],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 2500,
            'timeout' => 60,
        ]);

        $data = $result['data'];
        $data['overall_score'] = max(0, min(100, (int) $data['overall_score']));
        $data['strengths'] = array_slice($data['strengths'] ?? [], 0, 4);
        $data['weaknesses'] = array_slice($data['weaknesses'] ?? [], 0, 4);
        $data['recommendations'] = array_slice($data['recommendations'] ?? [], 0, 5);

        return ['data' => $data, 'meta' => $result['meta']];
    }
}
