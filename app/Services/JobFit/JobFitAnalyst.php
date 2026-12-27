<?php

namespace App\Services\JobFit;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * Compares a CV with a job post, requirement by requirement.
 * The AI lists the job's requirements and judges each one from the CV (with the evidence);
 * the SCORE is calculated here in code (score()), so it is stable and easy to explain.
 */
class JobFitAnalyst
{
    public const MET = 'met';

    public const PARTIAL = 'partial';

    public const MISSING = 'missing';

    private const IMPORTANCE_WEIGHT = ['must' => 2, 'nice' => 1];

    private const STATUS_VALUE = [self::MET => 1.0, self::PARTIAL => 0.5, self::MISSING => 0.0];

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @return array{data: array, meta: array}
     *
     * @throws AiException
     */
    public function analyze(array $job, string $cvText, string $githubText = ''): array
    {
        $audience = config('manarah.audience.description');
        $today = now()->format('F Y');
        $jobText = implode("\n", array_filter([
            'Title: '.($job['title'] ?? ''),
            ! empty($job['company_name']) ? 'Company: '.$job['company_name'] : null,
            'Job post:',
            Str::limit((string) ($job['description'] ?? ''), (int) config('manarah.job_fit.max_description_chars')),
        ]));

        $result = $this->ai->json('job_fit', [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'requirements' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'category' => ['type' => 'string', 'enum' => ['technical', 'tool', 'soft', 'experience', 'education', 'language', 'other']],
                            'importance' => ['type' => 'string', 'enum' => ['must', 'nice']],
                            'status' => ['type' => 'string', 'enum' => [self::MET, self::PARTIAL, self::MISSING]],
                            'evidence' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'note' => ['type' => 'string'],
                            'github_status' => ['type' => 'string', 'enum' => [self::MET, self::PARTIAL, self::MISSING]],
                            'github_evidence' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['name', 'category', 'importance', 'status', 'evidence', 'note', 'github_status', 'github_evidence'],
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
            'required' => ['summary', 'requirements', 'recommendations'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You are a senior IT recruiter on ManaraPath, a platform ONLY for {$audience}.
            Compare the candidate's CV with the job post, fairly and honestly. Today is {$today}.

            1) requirements: list what the job really asks for, 5-15 items, one skill/tool/qualification per item
               (split "React or Vue and REST APIs" into separate items; merge duplicates; skip fluff like "team player"
               unless the post stresses it). Use the job's own words for the name, short (e.g. "Laravel", "REST APIs",
               "Git", "Bachelor's in CS or related", "1+ year experience").
               importance: "must" = required / must have / minimum; "nice" = preferred / plus / bonus / nice to have.
               If the post doesn't say, judge it from how central it is to the role.
            2) status, judged ONLY from what is written in the CV:
               - met: clearly shown (used in a project, job, course or listed with real use).
               - partial: related or weaker evidence (a similar tool, only listed without use, less experience than asked).
               - missing: not in the CV.
               For a fresh graduate, graduation projects, internships, bootcamps and personal projects count as real
               experience with a tool. For "X years of experience": count internships/training; if less, it's partial.
               Never invent evidence and never assume a skill from another one (knowing React doesn't mean Angular).
            3) evidence: 1-2 short quotes or references from the CV (e.g. "Convene project: Laravel REST API").
               Empty list when missing.
            4) note: one short sentence. For partial/missing: what exactly is missing or how to close the gap.
            5) summary: 2-3 sentences, honest: how well the candidate fits, the main strengths and the main gaps.
               Speak to the candidate ("you"). No score in the text.
            5b) github_status / github_evidence: judged ONLY from the GITHUB section (skills found in the files of the
               candidate's public repositories). met = clearly shown there, partial = related, missing = not there or
               no GITHUB section. Evidence: repo name + what shows it (e.g. "Skyfall: 4 test files with Vitest").
               Keep "status" about the CV only: GitHub never changes it.
            6) recommendations: 3-6 concrete actions, most important first: what to add/highlight on the CV for this job
               (only true things), and what to learn or build to close the most important gaps.
            Write everything in clear English.
            TXT],
            ['role' => 'user', 'content' => "JOB POST:\n{$jobText}"],
            ['role' => 'user', 'content' => "CANDIDATE CV:\n".Str::limit($cvText, 12000)],
            ['role' => 'user', 'content' => "GITHUB (skills found in the candidate's public repositories):\n".($githubText ?: 'No GitHub scan.')],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 5000,
            'timeout' => 120,
        ]);

        $data = $result['data'];
        // Without a GitHub scan there is no GitHub status at all (not "missing").
        $data['requirements'] = array_map(fn ($item) => array_merge($item, $githubText === ''
            ? ['github_status' => null, 'github_evidence' => []]
            : ['github_evidence' => array_slice($item['github_evidence'] ?? [], 0, 2)]
        ), array_slice($data['requirements'] ?? [], 0, 15));

        return ['data' => $data, 'meta' => $result['meta']];
    }

    /**
     * The match score from 0 to 100: "must" counts double, "partial" counts half.
     * Soft skills always count single: a CV can't really prove them, so they shouldn't pull the score down much.
     * With $withGithub, a requirement found on GitHub counts with its GitHub status when that is better
     * (the "potential" score: what the CV would score if it showed those skills).
     */
    public static function score(array $requirements, bool $withGithub = false): ?int
    {
        $total = 0;
        $earned = 0;

        foreach ($requirements as $requirement) {
            $weight = ($requirement['category'] ?? '') === 'soft'
                ? 1
                : (self::IMPORTANCE_WEIGHT[$requirement['importance'] ?? 'nice'] ?? 1);
            $value = self::STATUS_VALUE[$requirement['status'] ?? self::MISSING] ?? 0;

            if ($withGithub && isset(self::STATUS_VALUE[$requirement['github_status'] ?? ''])) {
                $value = max($value, self::STATUS_VALUE[$requirement['github_status']]);
            }

            $total += $weight;
            $earned += $weight * $value;
        }

        return $total ? (int) round(100 * $earned / $total) : null;
    }

    /** Is anything found on GitHub at all? (Then a "potential" score is worth showing.) */
    public static function hasGithubEvidence(array $requirements): bool
    {
        foreach ($requirements as $requirement) {
            if (! empty($requirement['github_status'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The gaps to save for Skill Development: technical requirements that are missing or partial.
     *
     * @return array<int, array{skill_name: string, importance: string, reason: string}>
     */
    public static function gaps(array $requirements): array
    {
        $gaps = [];

        foreach ($requirements as $requirement) {
            if (! in_array($requirement['category'] ?? '', ['technical', 'tool'], true)
                || ! in_array($requirement['status'] ?? '', [self::MISSING, self::PARTIAL], true)) {
                continue;
            }

            $must = ($requirement['importance'] ?? '') === 'must';
            $missing = $requirement['status'] === self::MISSING;

            $gaps[] = [
                'skill_name' => Str::limit(trim($requirement['name']), 97),
                'importance' => $must ? ($missing ? 'high' : 'medium') : ($missing ? 'medium' : 'low'),
                'reason' => $requirement['note'] ?: 'Asked for in this job.',
            ];
        }

        return $gaps;
    }
}
