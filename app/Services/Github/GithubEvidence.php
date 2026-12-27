<?php

namespace App\Services\Github;

use App\Models\GithubScan;
use App\Models\GithubSkillFinding;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Matches a skill name (a Job-Fit requirement, a skill gap) with what the latest GitHub scan found.
 * "Unit tests" matches Vitest/Jest/PHPUnit…, "CSS compiler knowledge (Sass, LESS)" matches Sass, etc.
 */
class GithubEvidence
{
    /** A word in the skill name → the findings that prove it. */
    private const ALIASES = [
        '/\b(unit|automated)?\s*test(s|ing)?\b|\btdd\b/i' => ['Unit testing', 'Vitest', 'Jest', 'PHPUnit', 'Pest', 'React Testing Library', 'Cypress', 'Playwright', 'Mocha', 'pytest'],
        '/\b(sass|scss|less|css (pre)?processors?|css compiler)/i' => ['Sass', 'LESS'],
        '/\b(ci\s*\/?\s*cd|continuous integration|github actions|pipelines?)\b/i' => ['GitHub Actions (CI/CD)'],
        '/\b(docker|containers?)\b/i' => ['Docker'],
        '/\bnode(\.?js)?\b/i' => ['Node.js', 'Express', 'NestJS'],
        '/\b(sql|relational databases?|rdbms)\b/i' => ['MySQL', 'PostgreSQL', 'SQL', 'Prisma', 'Sequelize', 'SQLAlchemy'],
        '/\bnosql\b|\bmongo/i' => ['MongoDB'],
        '/\bapis?\b|\brest(ful)?\b/i' => ['REST APIs', 'Express', 'Laravel', 'NestJS', 'FastAPI', 'Django', 'Flask'],
        '/\bstate management\b/i' => ['Redux'],
    ];

    /** The findings of the user's latest finished scan (empty when there is none). */
    public static function latestFindings(User $user): Collection
    {
        $scan = $user->githubScans()->where('status', GithubScan::READY)->latest('id')->first();

        return $scan ? $scan->findings()->get() : collect();
    }

    /** @return Collection<GithubSkillFinding> the findings that prove this skill */
    public static function forSkill(string $skill, Collection $findings): Collection
    {
        $wanted = collect(self::ALIASES)
            ->filter(fn ($names, $pattern) => preg_match($pattern, $skill))
            ->flatten()
            ->all();
        $words = self::words($skill);

        return $findings->filter(function ($finding) use ($wanted, $words) {
            // A known kind of skill ("tests", "Sass"...): only its own proofs count (CSS is not Sass).
            if ($wanted) {
                return in_array($finding->skill_name, $wanted, true);
            }

            // Every word of the finding is a word of the skill ("Node.js" ⊂ "Node.js and Express").
            $findingWords = array_diff(self::words($finding->skill_name), ['js']);

            return $findingWords && ! array_diff($findingWords, $words);
        })->values();
    }

    /** One line per skill, for the AI (Job-Fit). */
    public static function summary(Collection $findings): string
    {
        return $findings->groupBy('skill_name')
            ->map(fn ($items, $skill) => "- {$skill}: ".$items->take(3)->map(fn ($item) => "{$item->repo_name} ({$item->evidence_summary})")->implode('; '))
            ->take(40)
            ->implode("\n");
    }

    private static function words(string $text): array
    {
        preg_match_all('/[a-z0-9#+]+/', mb_strtolower(str_replace('.js', ' js', $text)), $match);

        return array_values(array_unique($match[0]));
    }
}
