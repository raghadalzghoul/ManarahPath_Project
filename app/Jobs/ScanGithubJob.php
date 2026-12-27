<?php

namespace App\Jobs;

use App\Models\GithubScan;
use App\Services\Github\GithubClient;
use App\Services\Github\GithubException;
use App\Services\Github\SkillDetector;
use App\Services\Resume\ResumeContent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Scans the candidate's public GitHub repositories: what each one really shows (from its files,
 * not from AI), whether the CV mentions it, and simple tips to make the profile stronger.
 */
class ScanGithubJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // a retry would spend GitHub's hourly limit again

    public int $timeout = 240;

    private const MAX_REPOS = 10;

    private const MAX_MANIFESTS = 4;

    public function __construct(public GithubScan $scan)
    {
    }

    public function handle(GithubClient $github, SkillDetector $detector): void
    {
        $scan = $this->scan;
        $scan->forceFill(['status' => GithubScan::PROCESSING, 'error_message' => null])->save();

        try {
            $profile = $github->user($scan->github_username);
            $repos = $github->repos($scan->github_username, self::MAX_REPOS);
        } catch (GithubException $e) {
            $this->markFailed($e->getMessage());

            return;
        }

        $cvText = mb_strtolower($this->cvText());
        $summaries = [];
        $findings = [];

        foreach ($repos as $repo) {
            $fullName = $repo['full_name'];
            $branch = $repo['default_branch'] ?? 'main';

            try {
                $languages = $github->languages($fullName);
                $files = array_values(array_filter(
                    $github->files($fullName, $branch),
                    fn ($path) => ! preg_match('#(^|/)(node_modules|vendor|dist|build|\.next)/#', $path)
                ));
            } catch (GithubException $e) {
                // The limit was reached in the middle: keep what was scanned so far.
                Log::info('GitHub scan stopped early.', ['repo' => $fullName, 'error' => $e->getMessage()]);
                break;
            }

            // Dependency files (also in sub-folders: frontend/package.json, backend/composer.json).
            $manifests = [];
            foreach (array_slice(array_filter($files, fn ($path) => in_array(basename($path), ['package.json', 'composer.json', 'requirements.txt'], true)), 0, self::MAX_MANIFESTS) as $path) {
                if (($text = $github->raw($fullName, $branch, $path)) !== null) {
                    $manifests[$path] = $text;
                }
            }

            $readmePath = collect($files)->first(fn ($path) => (bool) preg_match('#^readme(\.(md|markdown|txt|rst))?$#i', $path));
            $readme = $readmePath ? (string) $github->raw($fullName, $branch, $readmePath, 8000) : '';

            $skills = $detector->detect($languages, $files, $manifests);

            foreach ($skills as $skill) {
                $findings[] = [
                    'skill_name' => mb_substr($skill['skill'], 0, 100),
                    'category' => $skill['category'],
                    'repo_name' => $repo['name'],
                    'evidence_url' => $skill['path']
                        ? $repo['html_url'].'/blob/'.rawurlencode($branch).'/'.implode('/', array_map('rawurlencode', explode('/', $skill['path'])))
                        : $repo['html_url'],
                    'evidence_summary' => $skill['summary'],
                    'found_in_resume' => $this->inCv($skill['skill'], $cvText),
                ];
            }

            $summaries[] = [
                'name' => $repo['name'],
                'url' => $repo['html_url'],
                'description' => $repo['description'],
                'homepage' => $repo['homepage'] ?: null,
                'stars' => $repo['stargazers_count'] ?? 0,
                'pushed_at' => $repo['pushed_at'] ?? null,
                'languages' => array_slice(array_keys($languages), 0, 4),
                'skills' => array_values(array_map(fn ($skill) => $skill['skill'], $skills)),
                'readme_chars' => mb_strlen(trim($readme)),
            ];
        }

        DB::transaction(function () use ($scan, $summaries, $findings, $profile) {
            $scan->findings()->delete();
            foreach ($findings as $finding) {
                $scan->findings()->create($finding + ['user_id' => $scan->user_id, 'status' => 'confirmed']);
            }

            $scan->forceFill([
                'status' => GithubScan::READY,
                'repos_scanned' => count($summaries),
                'repos' => $summaries,
                'tips' => $this->tips($profile, $summaries),
            ])->save();

            $scan->user->forceFill(['github_url' => $scan->github_url])->save();
        });
    }

    /** The CV the candidate uses most recently: an edited version, or the last uploaded file. */
    private function cvText(): string
    {
        $user = $this->scan->user;
        $version = $user->resumeVersions()->where('status', 'ready')->latest('updated_at')->first();
        $resume = $user->resumes()->where('status', 'ready')->latest('id')->first();

        if ($version && (! $resume || $version->updated_at >= $resume->updated_at)) {
            return ResumeContent::toText((array) $version->content);
        }

        return (string) $resume?->extracted_text;
    }

    private function inCv(string $skill, string $cvText): bool
    {
        if ($cvText === '') {
            return false;
        }

        $patterns = match ($skill) {
            'Unit testing' => ['unit test', 'testing', 'vitest', 'jest', 'phpunit', 'pest', 'pytest'],
            'GitHub Actions (CI/CD)' => ['github actions', 'ci/cd', 'ci / cd', 'continuous integration'],
            'Node.js' => ['node.js', 'nodejs', 'node js'],
            'REST APIs' => ['rest api', 'restful', 'api'],
            default => [mb_strtolower($skill)],
        };

        foreach ($patterns as $pattern) {
            if (preg_match('/(?<![a-z0-9])'.preg_quote($pattern, '/').'(?![a-z0-9])/i', $cvText)) {
                return true;
            }
        }

        return false;
    }

    /** Simple, factual tips about the profile (max 6). */
    private function tips(array $profile, array $repos): array
    {
        $tips = [];

        if (! $repos) {
            return [['repo' => null, 'text' => 'No public repositories were found. Make your best projects public so recruiters can see your code.']];
        }
        if (empty($profile['bio'])) {
            $tips[] = ['repo' => null, 'text' => 'Add a short bio to your GitHub profile: your field and the stack you work with.'];
        }

        foreach ($repos as $repo) {
            if ($repo['readme_chars'] < 300) {
                $tips[] = ['repo' => $repo['name'], 'text' => $repo['readme_chars'] === 0
                    ? 'Add a README: what the project does, the tech stack, how to run it, and a screenshot.'
                    : 'The README is very short: add what it does, the stack, how to run it, and a screenshot.'];
            } elseif (empty($repo['description'])) {
                $tips[] = ['repo' => $repo['name'], 'text' => 'Add a one-line description to the repository (it shows in search and on your profile).'];
            }
        }

        $latest = collect($repos)->max('pushed_at');
        if ($latest && Carbon::parse($latest)->lt(now()->subMonths(3))) {
            $tips[] = ['repo' => null, 'text' => 'No push in the last 3 months. Recent activity shows recruiters you are still building.'];
        }

        return array_slice($tips, 0, 6);
    }

    private function markFailed(string $message): void
    {
        $this->scan->forceFill(['status' => GithubScan::FAILED, 'error_message' => $message])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->scan->forceFill([
            'status' => GithubScan::FAILED,
            'error_message' => 'The scan didn\'t finish. Please try again later.',
        ])->save();
    }
}
