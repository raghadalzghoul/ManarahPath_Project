<?php

namespace App\Services\Scope;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ManaraPath is ONLY for fresh IT graduates.
 * Every feature checks a job here first: is it an IT job, and which level does it expect?
 *
 *   ok      → an IT job for fresh graduates / juniors
 *   senior  → an IT job that expects more experience: allowed, with a warning
 *   not_it  → not an IT job: refused
 *   invalid → not a job at all (random text...): refused
 */
class JobScopeGuard
{
    public const OK = 'ok';

    public const SENIOR = 'senior';

    public const NOT_IT = 'not_it';

    public const INVALID = 'invalid';

    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @param  array{title?: ?string, level?: ?string, description?: ?string, requirements?: ?string}  $job
     * @return array{status: string, field: ?string, level: string, reason: string}
     */
    public function check(array $job): array
    {
        $text = implode("\n", [
            'Title: '.($job['title'] ?? ''),
            'Level: '.($job['level'] ?? 'Not specified'),
            'Description: '.Str::limit((string) ($job['description'] ?? ''), 1500),
            'Requirements: '.Str::limit((string) ($job['requirements'] ?? ''), 1500),
        ]);

        $key = 'job-scope:'.md5(mb_strtolower($text));

        if ($saved = Cache::get($key)) {
            return $saved;
        }

        try {
            $result = $this->ask($text);
        } catch (AiException $e) {
            // Never block the candidate because the check itself failed (and don't cache it).
            Log::warning('Job scope check failed, allowing the job.', ['error' => $e->getMessage()]);

            return ['status' => self::OK, 'field' => null, 'level' => 'junior', 'reason' => 'check_failed'];
        }

        Cache::put($key, $result, now()->addDays((int) config('manarah.scope_cache_days')));

        return $result;
    }

    /** The message shown when a job is refused. */
    public static function refusal(string $status): string
    {
        return $status === self::INVALID
            ? 'Please enter a real job title, for example "Junior Laravel Developer".'
            : 'ManaraPath is made for technology (IT) jobs for fresh graduates. This job is outside the IT field, so we can\'t use it.';
    }

    /** The warning shown for an IT job that expects more experience. */
    public static function seniorWarning(): string
    {
        return 'This job asks for more experience than a fresh graduate usually has. '
            .'We\'ll still prepare you for it, so expect questions at the level of the job.';
    }

    /** @throws AiException */
    private function ask(string $jobText): array
    {
        $audience = config('manarah.audience.description');
        $fields = '- '.implode("\n- ", config('manarah.it_fields'));

        $result = $this->ai->json('job_scope', [
            'type' => 'object',
            'properties' => [
                'reason' => ['type' => 'string'], // written first: think, then decide
                'is_job' => ['type' => 'boolean'],
                'is_it' => ['type' => 'boolean'],
                'field' => ['type' => 'string'],
                'level' => ['type' => 'string', 'enum' => ['entry', 'junior', 'mid', 'senior']],
            ],
            'required' => ['reason', 'is_job', 'is_it', 'field', 'level'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You check jobs for ManaraPath, a career platform ONLY for {$audience}.

            Decide:
            - is_job: is this a real job (title or post)? Random text, a question or a person's name is not a job.
            - is_it: is the job in one of these IT fields?
            {$fields}
              Jobs that only USE computers (accountant, nurse, sales, teacher, translator, HR, marketing) are NOT IT.
            - field: the matching IT field from the list, or "other".
            - level: the experience the job expects:
              entry = internship, trainee, graduate program, 0-1 years
              junior = junior, 0-2 years
              mid = 2-5 years
              senior = 5+ years, senior, lead, principal, architect, manager, head of
              Use the title first, then the years in the requirements. If nothing is said, use "junior".

            First write a short "reason" (one sentence), then the other fields.
            TXT],
            ['role' => 'user', 'content' => $jobText],
        ], [
            'effort' => 'none',
            'max_tokens' => 200,
            'timeout' => 6,
        ]);

        $data = $result['data'];

        $status = match (true) {
            ! ($data['is_job'] ?? false) => self::INVALID,
            ! ($data['is_it'] ?? false) => self::NOT_IT,
            in_array($data['level'] ?? 'junior', ['mid', 'senior'], true) => self::SENIOR,
            default => self::OK,
        };

        return [
            'status' => $status,
            'field' => $data['field'] ?? null,
            'level' => $data['level'] ?? 'junior',
            'reason' => $data['reason'] ?? '',
        ];
    }
}
