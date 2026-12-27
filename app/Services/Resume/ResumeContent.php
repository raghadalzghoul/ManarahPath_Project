<?php

namespace App\Services\Resume;

/**
 * The structured CV (resume_versions.content): one shape for Enhance, the Builder and the PDF.
 * normalize() cleans whatever the browser sends into exactly that shape (known keys only,
 * strings trimmed and limited, lists limited), so the PDF and the AI always get clean data.
 */
class ResumeContent
{
    public const SECTIONS = ['summary', 'skills', 'experience', 'projects', 'education', 'certifications', 'extra'];

    /** Every CV uses this order (best for fresh graduates: projects are their strongest proof). */
    public const ORDER = ['summary', 'skills', 'projects', 'experience', 'education', 'certifications', 'extra'];

    /** The only profile links a CV header can have (one of each). */
    public const PROFILE_LINKS = ['linkedin' => 'LinkedIn', 'github' => 'GitHub', 'portfolio' => 'Portfolio'];

    public const PLACEHOLDER_PATTERN = '/\[add [^\]]+\]/i';

    private const MAX_ITEMS = 20;

    private const MAX_LINES = 12;

    /** A new, empty CV (the name and email come from the account). */
    public static function blank(string $name = '', string $email = ''): array
    {
        return self::normalize(['header' => ['name' => $name, 'email' => $email]]);
    }

    public static function normalize(array $input): array
    {
        $header = (array) ($input['header'] ?? []);

        $headings = [];
        foreach (array_diff(self::SECTIONS, ['extra']) as $key) {
            $headings[$key] = self::text($input['headings'][$key] ?? '', 60);
        }

        return [
            'headings' => $headings,
            'order' => self::ORDER,
            'header' => [
                'name' => self::text($header['name'] ?? '', 120),
                'headline' => self::text($header['headline'] ?? '', 120),
                'email' => self::text($header['email'] ?? '', 150),
                'phone' => self::text($header['phone'] ?? '', 40),
                'location' => self::text($header['location'] ?? '', 120),
                'links' => self::profileLinks($header['links'] ?? []),
            ],
            'summary' => self::text($input['summary'] ?? '', 1500),
            'skills' => self::items($input['skills'] ?? [], fn ($item) => [
                'group' => self::text($item['group'] ?? '', 60),
                'items' => self::lines($item['items'] ?? [], 40, 80),
            ], fn ($item) => $item['items'] !== []),
            'experience' => self::items($input['experience'] ?? [], fn ($item) => [
                'role' => self::text($item['role'] ?? '', 120),
                'company' => self::text($item['company'] ?? '', 120),
                'location' => self::text($item['location'] ?? '', 120),
                'start' => self::text($item['start'] ?? '', 30),
                'end' => self::text($item['end'] ?? '', 30),
                'bullets' => self::lines($item['bullets'] ?? []),
            ], fn ($item) => $item['role'] !== '' || $item['company'] !== '' || $item['bullets'] !== []),
            'projects' => self::items($input['projects'] ?? [], fn ($item) => [
                'name' => self::projectName(
                    self::text($item['name'] ?? '', 120),
                    $links = self::links($item['links'] ?? (! empty($item['link']) ? [['label' => 'Link', 'url' => $item['link']]] : []))
                ),
                'stack' => self::lines($item['stack'] ?? [], 20, 60),
                'links' => $links,
                'bullets' => self::lines($item['bullets'] ?? []),
            ], fn ($item) => $item['name'] !== '' || $item['bullets'] !== []),
            'education' => self::items($input['education'] ?? [], fn ($item) => [
                'degree' => self::text($item['degree'] ?? '', 150),
                'school' => self::text($item['school'] ?? '', 150),
                'start' => self::text($item['start'] ?? '', 30),
                'end' => self::text($item['end'] ?? '', 30),
                'details' => self::lines($item['details'] ?? []),
            ], fn ($item) => $item['degree'] !== '' || $item['school'] !== ''),
            'certifications' => self::items($input['certifications'] ?? [], fn ($item) => [
                'name' => self::text($item['name'] ?? '', 150),
                'issuer' => self::text($item['issuer'] ?? '', 120),
                'year' => self::text($item['year'] ?? '', 20),
            ], fn ($item) => $item['name'] !== ''),
            'extra' => self::items($input['extra'] ?? [], fn ($item) => [
                'title' => self::text($item['title'] ?? '', 60),
                'items' => self::lines($item['items'] ?? []),
            ], fn ($item) => $item['title'] !== '' || $item['items'] !== []),
        ];
    }

    /** The CV as plain text (for the AI, e.g. Job-Fit on a version built in the editor). */
    public static function toText(array $cv): string
    {
        $cv = self::normalize($cv);
        $header = $cv['header'];
        $lines = array_filter([
            $header['name'],
            $header['headline'],
            implode(' | ', array_filter([$header['phone'], $header['email'], $header['location']])),
            implode(' | ', array_map(fn ($link) => trim("{$link['label']} {$link['url']}"), $header['links'])),
        ]);
        $heading = fn (string $key, string $default) => "\n".strtoupper($cv['headings'][$key] ?: $default);
        $bullets = fn (array $items) => array_map(fn ($item) => "- {$item}", $items);

        foreach ($cv['order'] as $key) {
            $block = match ($key) {
                'summary' => $cv['summary'] ? [$heading('summary', 'Summary'), $cv['summary']] : [],
                'skills' => $cv['skills'] ? [$heading('skills', 'Skills'), ...array_map(
                    fn ($group) => trim(($group['group'] ? "{$group['group']}: " : '').implode(', ', $group['items'])),
                    $cv['skills']
                )] : [],
                'experience' => $cv['experience'] ? [$heading('experience', 'Experience'), ...array_merge(...array_map(
                    fn ($job) => [implode(' - ', array_filter([$job['role'], $job['company'], $job['location'], implode(' - ', array_filter([$job['start'], $job['end']]))])), ...$bullets($job['bullets'])],
                    $cv['experience']
                ))] : [],
                'projects' => $cv['projects'] ? [$heading('projects', 'Projects'), ...array_merge(...array_map(
                    // Keep the project links: without them the AI reviewer thinks the projects have no GitHub / demo.
                    fn ($project) => [implode(' | ', array_filter([
                        trim($project['name'].($project['stack'] ? ' ('.implode(', ', $project['stack']).')' : '')),
                        ...array_map(fn ($link) => trim("{$link['label']}: {$link['url']}"), $project['links']),
                    ])), ...$bullets($project['bullets'])],
                    $cv['projects']
                ))] : [],
                'education' => $cv['education'] ? [$heading('education', 'Education'), ...array_merge(...array_map(
                    fn ($item) => [implode(' - ', array_filter([$item['degree'], $item['school'], implode(' - ', array_filter([$item['start'], $item['end']]))])), ...$bullets($item['details'])],
                    $cv['education']
                ))] : [],
                'certifications' => $cv['certifications'] ? [$heading('certifications', 'Certifications'), ...array_map(
                    fn ($item) => '- '.implode(' - ', array_filter([$item['name'], $item['issuer'], $item['year']])),
                    $cv['certifications']
                )] : [],
                'extra' => array_merge(...array_map(
                    fn ($block) => ["\n".strtoupper($block['title']), ...$bullets($block['items'])],
                    $cv['extra'] ?: [['title' => '', 'items' => []]]
                )),
                default => [],
            };
            $lines = array_merge($lines, $block);
        }

        return trim(implode("\n", $lines));
    }

    /**
     * What the CV still needs before it can be downloaded as a PDF (empty list = ready).
     * Keeps people from downloading a CV with only a name in it.
     */
    public static function missingForPdf(?array $cv): array
    {
        $cv = self::normalize($cv ?? []);
        $skills = array_sum(array_map(fn ($group) => count($group['items']), $cv['skills']));

        return array_values(array_filter([
            $cv['header']['name'] === '' ? 'Your full name' : null,
            $cv['header']['email'] === '' ? 'Your email' : null,
            mb_strlen($cv['summary']) < 40 ? 'A summary (2-3 lines)' : null,
            $skills < 3 ? 'At least 3 skills' : null,
            $cv['projects'] === [] && $cv['experience'] === [] ? 'At least one project or experience' : null,
            $cv['education'] === [] ? 'Your education' : null,
            preg_match(self::PLACEHOLDER_PATTERN, json_encode($cv)) ? 'Replace every [add …] with your real detail' : null,
        ]));
    }

    /** Header links: LinkedIn, GitHub and Portfolio only, one of each, recognised from the address. */
    private static function profileLinks(mixed $values): array
    {
        $found = [];
        foreach (is_array($values) ? $values : [] as $link) {
            $url = self::text(is_array($link) ? ($link['url'] ?? '') : '', 300);
            if ($url === '') {
                continue;
            }
            if (! preg_match('~^https?://~i', $url)) {
                $url = 'https://'.ltrim($url, '/');
            }
            $type = match (true) {
                (bool) preg_match('~(^|\.)linkedin\.com/~i', parse_url($url, PHP_URL_HOST).'/') => 'linkedin',
                (bool) preg_match('~(^|\.)github\.com/~i', parse_url($url, PHP_URL_HOST).'/') => 'github',
                default => 'portfolio',
            };
            $found[$type] ??= ['label' => self::PROFILE_LINKS[$type], 'url' => $url];
        }

        // always LinkedIn, GitHub, Portfolio in that order
        return array_values(array_filter(array_map(fn ($type) => $found[$type] ?? null, array_keys(self::PROFILE_LINKS))));
    }

    private static function text(mixed $value, int $max = 400): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return mb_substr($value, 0, $max);
    }

    /** A list of short texts, empty ones removed. */
    private static function lines(mixed $values, int $maxCount = self::MAX_LINES, int $maxLength = 400): array
    {
        $lines = array_map(fn ($value) => self::text($value, $maxLength), is_array($values) ? $values : []);

        return array_slice(array_values(array_filter($lines, fn ($line) => $line !== '')), 0, $maxCount);
    }

    private static function links(mixed $values): array
    {
        $links = [];
        foreach (is_array($values) ? $values : [] as $link) {
            $url = self::text($link['url'] ?? '', 300);
            if ($url !== '') {
                $links[] = ['label' => self::text($link['label'] ?? '', 40), 'url' => $url];
            }
        }

        return array_slice($links, 0, 6);
    }

    /** Each item cleaned by $shape; empty items (by $keep) removed. */
    /**
     * "ManaraPath | Frontend GitHub | Backend GitHub" → "ManaraPath": a PDF often writes the link words next to
     * the project name. They're already kept as links, so they come off the name.
     */
    private static function projectName(string $name, array $links): string
    {
        $words = array_map('mb_strtolower', [...array_column($links, 'label'), 'github', 'live demo', 'demo', 'link', 'video', 'website']);
        $parts = array_map('trim', preg_split('/\s+[|·]\s+/u', $name));
        $kept = array_values(array_filter($parts, fn ($part, $index) => $index === 0 || ! in_array(mb_strtolower($part), $words, true)
            && ! preg_match('/^(frontend|backend|front-end|back-end)?\s*github( organization| repo)?$/i', $part), ARRAY_FILTER_USE_BOTH));

        return implode(' | ', $kept);
    }

    private static function items(mixed $values, callable $shape, callable $keep): array
    {
        $items = [];
        foreach (is_array($values) ? $values : [] as $value) {
            $item = $shape(is_array($value) ? $value : []);
            if ($keep($item)) {
                $items[] = $item;
            }
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
