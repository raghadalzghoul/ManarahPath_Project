<?php

namespace App\Services\Skills;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Skill Development: writes a learning plan for the skill gaps of one job.
 * The AI never writes links (they can be invented or dead): only search keywords,
 * which the page turns into real Google / YouTube / documentation searches.
 * Weeks and dates are calculated in code from the hours and the candidate's hours per week.
 */
class GrowthPlanner
{
    public const TYPES = ['course', 'reading', 'practice', 'project'];

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @param  array  $gaps  [{name, importance, reason}]
     * @return array{data: array, meta: array}
     *
     * @throws AiException
     */
    public function plan(string $jobTitle, array $gaps, int $hoursPerWeek, ?string $cvText): array
    {
        $audience = config('manarah.audience.description');
        $list = collect($gaps)->map(fn ($gap) => "- {$gap['name']} (importance: {$gap['importance']}): {$gap['reason']}")->implode("\n");

        $result = $this->ai->json('growth_plan', [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string'],
                'steps' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'skill' => ['type' => 'string'],
                            'type' => ['type' => 'string', 'enum' => self::TYPES],
                            'title' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'search_keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'estimated_hours' => ['type' => 'integer'],
                            'proof' => ['type' => 'string'],
                            'cv_project' => ['type' => 'string'],
                        ],
                        'required' => ['skill', 'type', 'title', 'description', 'search_keywords', 'estimated_hours', 'proof', 'cv_project'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['summary', 'steps'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You are a senior software mentor on ManaraPath, a platform ONLY for {$audience}.
            Write a practical learning plan that closes the candidate's skill gaps for the job "{$jobTitle}".
            They have about {$hoursPerWeek} hours per week.

            For each skill gap (most important first), 2-4 steps in this order: learn the basics (course or reading),
            practice (small exercises), then a small project or a change to one of THEIR projects that proves the skill.
            Then ONE final "capstone" step (skill = "Capstone") that combines several gaps in one portfolio project,
            ideally built on one of their real projects from the CV.

            Each step:
            - skill: exactly the gap's name as given (or "Capstone").
            - title: short and concrete ("Convert the Skyfall React app to TypeScript").
            - description: 1-3 sentences: what to do and what "done" means.
            - search_keywords: 1-3 search phrases to find good free material (e.g. "TypeScript for React beginners").
              NEVER write URLs, course names you are not sure exist, or prices.
            - estimated_hours: realistic for a fresh graduate (1-20).
            - proof: how they will SHOW it (e.g. "GitHub repo with tests passing in CI; add 'Vitest' to the CV project").
            - cv_project: if the step is built on one of the candidate's own projects named in the CV, that project's name
              exactly as written in the CV (e.g. "Skyfall Enterprises"); otherwise "". Never name a project that isn't in the CV.
            Build on what the CV shows they already know (e.g. React → TypeScript with React).
            summary: 2 sentences to the candidate ("you"): what the plan covers and the end result.
            Clear, simple English.
            TXT],
            ['role' => 'user', 'content' => "SKILL GAPS:\n{$list}"],
            ['role' => 'user', 'content' => 'CANDIDATE CV:'."\n".($cvText ? Str::limit($cvText, 6000) : 'Not available.')],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 5000,
            'timeout' => 120,
        ]);

        $data = $result['data'];
        $data['steps'] = array_slice(array_map(fn ($step) => [
            'skill' => trim($step['skill']),
            'type' => in_array($step['type'], self::TYPES, true) ? $step['type'] : 'practice',
            'title' => Str::limit(trim($step['title']), 250, ''),
            'description' => trim($step['description']),
            // A safety net: no links, even if the AI wrote one.
            'search_keywords' => array_slice(array_values(array_filter(array_map(
                fn ($keyword) => trim(preg_replace('#\S*(https?://|www\.)\S*#i', '', $keyword)),
                $step['search_keywords'] ?? []
            ))), 0, 3),
            'estimated_hours' => max(1, min(40, (int) $step['estimated_hours'])),
            'proof' => trim($step['proof']),
            // Only a project really named in the CV (the AI can't invent one).
            'cv_project' => self::cvProject((string) ($step['cv_project'] ?? ''), $cvText),
        ], $data['steps'] ?? []), 0, 25);

        return ['data' => $data, 'meta' => $result['meta']];
    }

    /** The CV project a step is built on, only if that name is really in the CV text. */
    private static function cvProject(string $name, ?string $cvText): ?string
    {
        $name = trim($name);

        return $name !== '' && $cvText && mb_stripos($cvText, $name) !== false ? Str::limit($name, 150, '') : null;
    }

    /** Is this an IT skill? (A skill added by hand.) Cached; never blocks the candidate if the check fails. */
    public function isItSkill(string $skill): bool
    {
        $key = 'skill-scope:'.md5(mb_strtolower(trim($skill)));

        if (Cache::has($key)) {
            return (bool) Cache::get($key);
        }

        try {
            $result = $this->ai->json('skill_scope', [
                'type' => 'object',
                'properties' => ['is_it' => ['type' => 'boolean']],
                'required' => ['is_it'],
                'additionalProperties' => false,
            ], [
                ['role' => 'developer', 'content' => 'Is this a skill used in IT / technology jobs (programming, tools, '
                    .'frameworks, databases, cloud, networking, security, data, UI/UX, testing, IT support, or a soft '
                    .'skill like communication)? Answer is_it. Random text or a non-IT profession skill = false.'],
                ['role' => 'user', 'content' => Str::limit($skill, 100)],
            ], ['model' => config('interview.analysis.model'), 'effort' => 'low', 'max_tokens' => 50, 'timeout' => 20]);
        } catch (AiException $e) {
            // Don't cache a failed check.
            Log::warning('Skill scope check failed, allowing the skill.', ['error' => $e->getMessage()]);

            return true;
        }

        $isIt = (bool) $result['data']['is_it'];
        Cache::put($key, $isIt, now()->addDays((int) config('manarah.scope_cache_days')));

        return $isIt;
    }
}
