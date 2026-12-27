<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ScanGithubJob;
use App\Models\GithubScan;
use App\Services\Github\GithubClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** GitHub scan: the skills the candidate's public repositories really show. */
class GithubController extends Controller
{
    private const RESCAN_AFTER_MINUTES = 10;

    /** GET /api/github  →  my latest scan (data: null if never scanned) */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $scan = $user->githubScans()->with('findings')->latest('id')->first();

        return response()->json(['data' => $scan ? $this->present($scan) : null, 'github_url' => $user->github_url]);
    }

    /** POST /api/github/scan  {github: "username" or "https://github.com/username"} */
    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate(['github' => ['required', 'string', 'max:200']]);
        $username = GithubClient::username($data['github']);

        if (! $username) {
            throw ValidationException::withMessages([
                'github' => 'Please write your GitHub username or profile link, e.g. https://github.com/your-name',
            ]);
        }

        $user = $request->user();
        abort_if(
            $user->githubScans()->whereIn('status', [GithubScan::PENDING, GithubScan::PROCESSING])->where('created_at', '>', now()->subMinutes(5))->exists(),
            409,
            'A scan is already running. Please wait a moment.'
        );

        // The same account again within 10 minutes: nothing new to find, and it spends GitHub's hourly limit.
        $last = $user->githubScans()->where('status', GithubScan::READY)->latest('id')->first();
        if ($last && strcasecmp($last->github_username, $username) === 0 && $last->created_at->gt(now()->subMinutes(self::RESCAN_AFTER_MINUTES))) {
            $minutes = max(1, (int) ceil(now()->diffInSeconds($last->created_at->copy()->addMinutes(self::RESCAN_AFTER_MINUTES)) / 60));
            abort(429, "You just scanned this account. You can scan it again in {$minutes} min, after you push new code.");
        }

        $scan = $user->githubScans()->create([
            'github_url' => "https://github.com/{$username}",
            'github_username' => $username,
            'status' => GithubScan::PENDING,
        ]);

        ScanGithubJob::dispatch($scan);

        return response()->json(['data' => $this->present($scan->load('findings'))], 201);
    }

    private function present(GithubScan $scan): array
    {
        $findings = $scan->findings;

        return [
            'id' => $scan->id,
            'username' => $scan->github_username,
            'url' => $scan->github_url,
            'status' => $scan->status,
            'error_message' => $scan->error_message,
            'repos_scanned' => $scan->repos_scanned,
            'repos' => $scan->repos ?? [],
            'tips' => $scan->tips ?? [],
            // One line per skill, with every repository that proves it.
            'skills' => $findings->groupBy('skill_name')->map(fn ($items, $skill) => [
                'name' => $skill,
                'category' => $items->first()->category,
                'in_cv' => $items->contains('found_in_resume', true),
                'repos' => $items->map(fn ($item) => [
                    'name' => $item->repo_name,
                    'url' => $item->evidence_url,
                    'summary' => $item->evidence_summary,
                ])->values(),
            ])->sortBy(fn ($skill) => [$skill['in_cv'] ? 1 : 0, -count($skill['repos'])])->values(),
            'created_at' => $scan->created_at,
        ];
    }
}
