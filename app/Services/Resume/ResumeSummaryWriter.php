<?php

namespace App\Services\Resume;

use App\Services\AI\OpenAiClient;

/**
 * Writes a CV summary from three short answers the candidate typed in the editor:
 * who they are, what they work on, and the role they want. Uses ONLY those answers.
 */
class ResumeSummaryWriter
{
    public function __construct(private OpenAiClient $ai)
    {
    }

    /** @param array{background: string, work: string, goal: string} $answers */
    public function write(array $answers): string
    {
        $audience = config('manarah.audience.description');

        $result = $this->ai->json('resume_summary', [
            'type' => 'object',
            'properties' => ['summary' => ['type' => 'string']],
            'required' => ['summary'],
            'additionalProperties' => false,
        ], [
            ['role' => 'developer', 'content' => <<<TXT
            You write the summary at the top of a CV, for {$audience}.
            Write 2-3 sentences (40-70 words) in clear, professional English, without "I" (e.g. "Computer Science graduate who…").
            Use ONLY the facts in the candidate's three answers: never invent degrees, years, numbers, companies or skills.
            Keep it GENERAL: name the broad areas they work in (e.g. full-stack web development, backend services, databases),
            not a long list of tools. End with the role they want. No clichés ("hard-working", "team player", "passionate").
            If an answer is in Arabic, translate it. Return only the summary text.
            TXT],
            ['role' => 'user', 'content' => "Who I am: {$answers['background']}\nWhat I work on: {$answers['work']}\nThe role I want: {$answers['goal']}"],
        ], [
            'model' => config('interview.analysis.model'),
            'effort' => 'low',
            'max_tokens' => 400,
            'timeout' => 30,
        ]);

        return trim((string) ($result['data']['summary'] ?? ''));
    }
}
