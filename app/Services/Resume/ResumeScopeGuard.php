<?php

namespace App\Services\Resume;

use App\Services\AI\AiException;
use App\Services\AI\OpenAiClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ManaraPath is ONLY for fresh IT graduates: is this text an IT CV?
 * (The same idea as JobScopeGuard, for CVs.)
 */
class ResumeScopeGuard
{
    public function __construct(private OpenAiClient $ai)
    {
    }

    /**
     * @return array{is_resume: bool, is_it: bool, english: bool, years_experience: int, field: string, reason: string}
     */
    public function check(string $text): array
    {
        $audience = config('manarah.audience.description');
        $fields = '- '.implode("\n- ", config('manarah.it_fields'));

        try {
            $result = $this->ai->json('resume_scope', [
                'type' => 'object',
                'properties' => [
                    'reason' => ['type' => 'string'], // written first: think, then decide
                    'is_resume' => ['type' => 'boolean'],
                    'is_it' => ['type' => 'boolean'],
                    'english' => ['type' => 'boolean'],
                    'years_experience' => ['type' => 'integer'],
                    'field' => ['type' => 'string'],
                ],
                'required' => ['reason', 'is_resume', 'is_it', 'english', 'years_experience', 'field'],
                'additionalProperties' => false,
            ], [
                ['role' => 'developer', 'content' => <<<TXT
                You check uploaded files for ManaraPath, a career platform ONLY for {$audience}.

                Decide:
                - is_resume: is this text a CV / resume (not an article, a letter, a certificate or random text)?
                - is_it: is the person's education or experience in one of these IT fields?
                {$fields}
                  A CS / IT / software / computer engineering student or graduate counts as IT, even with no jobs yet.
                  Someone whose background is accounting, nursing, sales, teaching... is NOT IT.
                - english: is the CV written in English?
                - years_experience: full-time work experience in years (internships and training count as 0).
                - field: the closest IT field from the list, or "other".

                First write a short "reason" (one sentence), then the other fields.
                TXT],
                ['role' => 'user', 'content' => Str::limit($text, 6000)],
            ], [
                'effort' => 'none',
                'max_tokens' => 200,
                'timeout' => 8,
            ]);
        } catch (AiException $e) {
            // Never block the user because the check itself failed.
            Log::warning('Resume scope check failed, allowing the CV.', ['error' => $e->getMessage()]);

            return ['is_resume' => true, 'is_it' => true, 'english' => true, 'years_experience' => 0, 'field' => 'other', 'reason' => 'check_failed'];
        }

        return $result['data'];
    }
}
