<?php

namespace App\Services\Resume;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * Tailors one CV to one job (after Job-Fit), WITHOUT inventing anything:
 * it reorders, puts the matching projects/skills first, and uses the job's words for things
 * the candidate really has. Missing skills are never added: they go to "to_do".
 * Two safety nets run after the AI: no new numbers, no new skills.
 */
class ResumeTailor
{
    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @param  array  $job  title, company_name, description
     * @param  string  $source  the CV: structured JSON (a version) or plain text (an uploaded file)
     * @param  string  $sourceText  the CV as plain text (for the safety nets)
     * @param  array  $requirements  the Job-Fit requirements (name, importance, status, evidence)
     * @return array{data: array, meta: array}
     *
     * @throws AiException
     */
    public function tailor(array $job, string $source, string $sourceText, array $requirements): array
    {
        $audience = config('manarah.audience.description');
        $today = now()->format('F Y');
        $placeholder = ResumeEnhancer::PLACEHOLDER;

        $fit = collect($requirements)
            ->map(fn ($item) => sprintf(
                '- [%s] %s: %s%s',
                $item['importance'] ?? 'nice',
                $item['name'] ?? '',
                strtoupper($item['status'] ?? 'missing'),
                ! empty($item['evidence']) ? ' (CV: '.implode('; ', $item['evidence']).')' : ''
            ))
            ->implode("\n");

        $jobText = implode("\n", array_filter([
            'Title: '.($job['title'] ?? ''),
            ! empty($job['company_name']) ? 'Company: '.$job['company_name'] : null,
            Str::limit((string) ($job['description'] ?? ''), 6000),
        ]));

        $result = $this->ai->json('resume_tailor', [
            'type' => 'object',
            'properties' => [
                'cv' => ResumeEnhancer::cvSchema(),
                'changes' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'section' => ['type' => 'string', 'enum' => ResumeEnhancer::SECTIONS],
                            'before' => ['type' => 'string'],
                            'after' => ['type' => 'string'],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['section', 'before', 'after', 'reason'],
                        'additionalProperties' => false,
                    ],
                ],
                'to_do' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['cv', 'changes', 'to_do'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You are a senior IT recruiter and CV writer on ManaraPath, a platform ONLY for {$audience}.
            Tailor the candidate's CV to ONE job, so a recruiter and an ATS see the match quickly.
            Today is {$today}: dates up to this month are in the past.

            NEVER INVENT. Use only facts in the CV: no new skills, tools, technologies, numbers, employers, titles,
            dates or responsibilities. A requirement marked MISSING below must NOT appear anywhere in the CV:
            put it in to_do instead (e.g. "Learn TypeScript, then add it here").
            If a bullet would be stronger with a result the CV doesn't give, write {$placeholder} (at most once per bullet).

            WHAT TAILORING MEANS:
            - Order: inside each section, put the jobs/projects that match the job's requirements first.
              Inside Skills, put the matching groups/skills first. Keep the candidate's section order and headings,
              unless moving one section up clearly helps for this job (say why in changes).
            - Wording: where the candidate really has a requirement, use the job's own words for it
              (e.g. the job says "responsive design" and the CV says "mobile-friendly pages" → "responsive design").
              This helps ATS keyword matching. Only for things the CV truly shows (MET or PARTIAL below).
            - Bullets: rewrite a matching bullet to make the relevant part clear (what they built, with which tool).
            - Headline: may name the job's field only if the CV supports it (e.g. "Full-Stack JavaScript Developer"
              when the CV is mostly JavaScript). Otherwise keep it.
            - Summary: keep it GENERAL (no specific technologies, tools or project names), but point it to this
              kind of role and field.
            - Don't remove real content; you may shorten less relevant bullets.
            - Keep links, dates and the candidate's formats exactly as they are.

            Return:
            - cv: the full tailored CV (same structure; headings and order as described).
            - changes: only real changes (0-10), most important first. before = original wording (short),
              after = new wording, reason = how it helps for THIS job, one short sentence.
            - to_do: up to 5 things only the candidate can do for this job (learn a missing skill, add a real number…).
            TXT],
            ['role' => 'user', 'content' => "JOB:\n{$jobText}"],
            ['role' => 'user', 'content' => "JOB-FIT RESULT (what the CV already shows for each requirement):\n{$fit}"],
            ['role' => 'user', 'content' => "CANDIDATE CV:\n".Str::limit($source, 14000)],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 7000,
            'timeout' => 150,
        ]);

        $data = $result['data'];
        $data['cv'] = ResumeEnhancer::removeInventedNumbers($data['cv'], $sourceText);
        $data['cv'] = ResumeEnhancer::removeInventedSkills($data['cv'], $sourceText);
        $data['cv'] = ResumeContent::normalize($data['cv']);
        $data['changes'] = array_slice(ResumeEnhancer::realChanges($data['changes'] ?? []), 0, 10);
        $data['to_do'] = array_slice($data['to_do'] ?? [], 0, 5);

        return ['data' => $data, 'meta' => $result['meta']];
    }
}
