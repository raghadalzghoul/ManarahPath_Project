<?php

namespace App\Services\Resume;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Str;

/**
 * Improves a fresh IT graduate's CV (English only) WITHOUT inventing anything.
 * It returns the CV in the structured shape (the same one the Builder and the PDF use)
 * + the list of changes (before → after, with the reason) + what only the candidate can add.
 */
class ResumeEnhancer
{
    /** Written wherever a number or a fact is needed that only the candidate knows. */
    public const PLACEHOLDER = '[add number]';

    public const SECTIONS = ['header', 'summary', 'skills', 'experience', 'projects', 'education', 'certifications', 'extra'];

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @param  array  $recommendations  the latest CV review's recommendations (may be empty)
     * @return array{data: array, meta: array}
     *
     * @throws AiException
     */
    public function enhance(string $text, array $recommendations = []): array
    {
        $audience = config('manarah.audience.description');
        $today = now()->format('F Y');
        $placeholder = self::PLACEHOLDER;
        $advice = collect($recommendations)
            ->map(fn ($item) => "- [{$item['priority']}] {$item['title']}: {$item['detail']}")
            ->implode("\n") ?: '- (no review yet)';

        $result = $this->ai->json('resume_enhance', [
            'type' => 'object',
            'properties' => [
                'cv' => self::cvSchema(),
                'changes' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'section' => ['type' => 'string', 'enum' => self::SECTIONS],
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
            Improve the candidate's CV for entry-level / junior IT jobs and ATS software.
            Today is {$today}: dates up to this month are in the past.

            EDIT, DON'T REWRITE. Act like a careful editor, not a ghost-writer:
            - Keep everything that is already good EXACTLY as the candidate wrote it: the headline, the section order,
              where each item sits (e.g. a graduation project under Education stays there), the skill groups and their
              names, the date format, and every bullet that is already clear.
            - Change something ONLY when the change clearly helps a recruiter or an ATS: a vague or weak bullet,
              a grammar mistake, a missing action verb, a cliché, a really inconsistent format, a missing section.
            - Formatting-only or same-meaning changes are NOT improvements: don't make them.
            - A good CV gets few changes. That is the correct result, not a failure.

            THE MOST IMPORTANT RULE: never invent anything. Use ONLY facts written in the CV:
            no new numbers, percentages, users, companies, job titles, dates, grades, skills, tools or awards.
            - Where a bullet would be stronger with a result the CV doesn't give, write the placeholder {$placeholder}
              (e.g. "Cut page load time by {$placeholder}%"). Use it at most once per bullet and only where it really helps.
            - You MAY: rewrite wording, start bullets with strong action verbs, split or merge bullets, reorder sections
              and bullets, group the skills, write a better summary from facts in the CV, fix grammar and consistency.
            - Keep every real project, job, degree and link. Don't drop content unless it is a pure duplicate.
            - Bullets: 1-2 lines each, past tense for finished work, present tense for ongoing work.
            - Summary: GENERAL, 2-3 lines: who the candidate is (degree), the broad areas they work in
              (e.g. full-stack web development, frontend, backend, databases), what they bring, and the role they want.
              NO specific technologies, frameworks, tools or project names in it: the Skills and Projects sections show
              those, and the summary must not limit the candidate to a few skills. If their summary is already general,
              only fix what is weak (clichés, first-person mix, vague phrases).
            - Skills: if they are already grouped, keep the groups and their names. Only group them if they are not.
              Only skills that appear in the CV.
            - Dates: keep the candidate's format if it is already consistent (e.g. "Sep 2025 - Feb 2026").
              Empty string if the CV has none.
            - Links: if the text ends with "LINKS IN THE FILE", put each link where it belongs (header links, or the
              project's links). Keep the candidate's own link words as the label (e.g. "GitHub", "Frontend GitHub",
              "Backend GitHub", "GitHub Organization"). A project may have several links. Links are never a "change".
            - The CV's look: copy the candidate's own section headings exactly as written into "headings"
              (e.g. "PROFESSIONAL SUMMARY", "TECHNICAL SKILLS", "WORK EXPERIENCE"); use a standard heading only for a
              section you had to add. "order" = the sections in the same order as in the CV.
            - Anything unknown: use an empty string or an empty list. Never write "N/A".
            TXT],
            ['role' => 'user', 'content' => "CV TEXT:\n".Str::limit($text, 12000)],
            ['role' => 'user', 'content' => <<<TXT
            The latest review of this CV recommended (use it only where it fits: the rules above always win):
            {$advice}

            Return:
            - cv: the full improved CV.
            - changes: ONLY the real improvements you made (0-8), most important first. before = the original wording
              (short quote, or "(missing)" if you added something), after = the new wording, reason = one short sentence.
              One item per real change: never list a text that you kept as it was.
            - to_do: up to 5 things ONLY the candidate can add (e.g. "Add the number of users of Convene"), short.
            TXT],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 7000,
            'timeout' => 150,
        ]);

        $data = $result['data'];
        $data['cv'] = self::removeInventedNumbers($data['cv'], $text);
        $data['changes'] = array_slice(self::realChanges($data['changes'] ?? []), 0, 8);
        $data['to_do'] = array_slice($data['to_do'] ?? [], 0, 5);

        return ['data' => $data, 'meta' => $result['meta']];
    }

    /** Drops "changes" whose before and after are the same text (only spaces, punctuation or case differ). */
    public static function realChanges(array $changes): array
    {
        $normalize = fn ($text) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $text));

        return array_values(array_filter(
            $changes,
            fn ($change) => $normalize($change['before'] ?? '') !== $normalize($change['after'] ?? '')
        ));
    }

    /**
     * A safety net for the no-invention rule: a number in a summary or a bullet that is NOT in the
     * original CV (e.g. "by 40%") becomes the placeholder, so the candidate writes the real one.
     */
    public static function removeInventedNumbers(array $cv, string $original): array
    {
        $known = [];
        preg_match_all('/\d+(?:[.,]\d+)?/', $original, $found);
        foreach ($found[0] as $number) {
            $known[str_replace(',', '', $number)] = true;
        }

        $clean = function (string $line) use ($known): string {
            return preg_replace_callback('/(?<![\w.])\d+(?:[.,]\d+)?(?![\w.])/', function ($match) use ($known) {
                return isset($known[str_replace(',', '', $match[0])]) ? $match[0] : self::PLACEHOLDER;
            }, $line);
        };

        $cv['summary'] = $clean((string) ($cv['summary'] ?? ''));

        foreach (['experience', 'projects'] as $section) {
            foreach ($cv[$section] ?? [] as $index => $item) {
                $cv[$section][$index]['bullets'] = array_map($clean, $item['bullets'] ?? []);
            }
        }

        return $cv;
    }

    /**
     * A safety net for skills: a skill or technology that is NOT in the original CV (e.g. "TypeScript"
     * copied from the job post) is removed. Every word of the item must appear in the original text,
     * so a reworded item ("REST APIs" for "RESTful APIs") is kept, but a new technology is not.
     */
    public static function removeInventedSkills(array $cv, string $original): array
    {
        $source = preg_replace('/[^a-z0-9]+/', '', mb_strtolower($original));

        $known = function (string $item) use ($source): bool {
            preg_match_all('/[a-z0-9]+/', mb_strtolower($item), $words);
            foreach ($words[0] as $word) {
                // "apis" → "api" also counts (plural), "node.js" → "nodejs".
                if (strlen($word) >= 2 && ! str_contains($source, $word) && ! str_contains($source, rtrim($word, 's'))) {
                    return false;
                }
            }

            return true;
        };

        foreach ($cv['skills'] ?? [] as $index => $group) {
            $cv['skills'][$index]['items'] = array_values(array_filter($group['items'] ?? [], $known));
        }
        $cv['skills'] = array_values(array_filter($cv['skills'] ?? [], fn ($group) => ! empty($group['items'])));

        foreach ($cv['projects'] ?? [] as $index => $project) {
            $cv['projects'][$index]['stack'] = array_values(array_filter($project['stack'] ?? [], $known));
        }

        return $cv;
    }

    /** The structured CV: the same JSON shape is used by Enhance, the Builder and the PDF template. */
    public static function cvSchema(): array
    {
        $text = ['type' => 'string'];
        $list = ['type' => 'array', 'items' => ['type' => 'string']];
        $object = fn (array $properties) => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];

        $sections = ['summary', 'skills', 'experience', 'projects', 'education', 'certifications', 'extra'];

        return $object([
            'headings' => $object(array_fill_keys(array_diff($sections, ['extra']), $text)),
            'order' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $sections]],
            'header' => $object([
                'name' => $text,
                'headline' => $text,
                'email' => $text,
                'phone' => $text,
                'location' => $text,
                'links' => ['type' => 'array', 'items' => $object(['label' => $text, 'url' => $text])],
            ]),
            'summary' => $text,
            'skills' => ['type' => 'array', 'items' => $object(['group' => $text, 'items' => $list])],
            'experience' => ['type' => 'array', 'items' => $object([
                'role' => $text, 'company' => $text, 'location' => $text, 'start' => $text, 'end' => $text, 'bullets' => $list,
            ])],
            'projects' => ['type' => 'array', 'items' => $object([
                'name' => $text, 'stack' => $list,
                'links' => ['type' => 'array', 'items' => $object(['label' => $text, 'url' => $text])],
                'bullets' => $list,
            ])],
            'education' => ['type' => 'array', 'items' => $object([
                'degree' => $text, 'school' => $text, 'start' => $text, 'end' => $text, 'details' => $list,
            ])],
            'certifications' => ['type' => 'array', 'items' => $object(['name' => $text, 'issuer' => $text, 'year' => $text])],
            'extra' => ['type' => 'array', 'items' => $object(['title' => $text, 'items' => $list])],
        ]);
    }
}
