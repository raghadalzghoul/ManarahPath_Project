<?php

namespace App\Services\Github;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Reads PUBLIC GitHub data. API calls are limited (60/hour without a token), so files
 * (package.json, README...) are read from raw.githubusercontent.com, which doesn't count.
 */
class GithubClient
{
    /** "https://github.com/raghad" or "raghad" → "raghad" (or null if it isn't a GitHub username). */
    public static function username(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('~^(?:https?://)?(?:www\.)?github\.com/([A-Za-z0-9-]{1,39})/?(?:[?#].*)?$~i', $input, $match)) {
            return $match[1];
        }

        return preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,37}[A-Za-z0-9])?$/', $input) ? $input : null;
    }

    public function user(string $username): array
    {
        return $this->get("/users/{$username}", notFound: 'There is no GitHub account with this username.');
    }

    /** The candidate's own public repositories (no forks), most recently updated first. */
    public function repos(string $username, int $limit): array
    {
        $repos = $this->get("/users/{$username}/repos", ['per_page' => 100, 'sort' => 'pushed', 'type' => 'owner']);

        return array_slice(array_values(array_filter($repos, fn ($repo) => ! ($repo['fork'] ?? false) && ! ($repo['archived'] ?? false) && ($repo['size'] ?? 0) > 0)), 0, $limit);
    }

    /** ["TypeScript" => 12345 bytes, ...] */
    public function languages(string $fullName): array
    {
        return $this->get("/repos/{$fullName}/languages");
    }

    /** Every file path of the default branch (GitHub may cut very big trees). */
    public function files(string $fullName, string $branch): array
    {
        $tree = $this->get("/repos/{$fullName}/git/trees/".rawurlencode($branch), ['recursive' => 1], allowEmpty: true);

        return array_values(array_map(
            fn ($item) => $item['path'],
            array_filter($tree['tree'] ?? [], fn ($item) => ($item['type'] ?? '') === 'blob')
        ));
    }

    /** A text file of the repository (null if it doesn't exist). Not counted in the API limit. */
    public function raw(string $fullName, string $branch, string $path, int $maxChars = 20000): ?string
    {
        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'ManaraPath'])
            ->get(config('services.github.raw_url')."/{$fullName}/".rawurlencode($branch).'/'.implode('/', array_map('rawurlencode', explode('/', $path))));

        return $response->successful() ? mb_substr($response->body(), 0, $maxChars) : null;
    }

    private function get(string $path, array $query = [], ?string $notFound = null, bool $allowEmpty = false): array
    {
        $response = $this->http()->get($path, $query);

        if ($response->status() === 404 || ($allowEmpty && $response->status() === 409)) {
            if ($notFound) {
                throw new GithubException($notFound);
            }

            return [];
        }

        $this->failOnLimit($response);

        if (! $response->successful()) {
            throw new GithubException("GitHub didn't answer ({$response->status()}). Please try again later.");
        }

        return (array) $response->json();
    }

    private function failOnLimit(Response $response): void
    {
        if (in_array($response->status(), [403, 429], true) && $response->header('X-RateLimit-Remaining') === '0') {
            $reset = (int) $response->header('X-RateLimit-Reset');
            $minutes = $reset ? max(1, (int) ceil(($reset - time()) / 60)) : 60;

            throw new GithubException("GitHub's hourly limit was reached. Please try again in about {$minutes} minutes.");
        }
    }

    private function http(): PendingRequest
    {
        $request = Http::baseUrl(config('services.github.url'))
            ->timeout(20)
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'ManaraPath', 'X-GitHub-Api-Version' => '2022-11-28']);

        return config('services.github.token') ? $request->withToken(config('services.github.token')) : $request;
    }
}
