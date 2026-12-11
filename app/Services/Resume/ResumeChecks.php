<?php

namespace App\Services\Resume;

/**
 * Simple, reliable checks on the CV text (no AI): what an ATS (the software companies use
 * to read CVs) and a recruiter look for first.
 */
class ResumeChecks
{
    /** @return array<int, array{key: string, label: string, passed: bool, detail: string}> */
    public function run(string $text): array
    {
        $words = str_word_count($text);
        $lines = array_filter(array_map('trim', explode("\n", $text)), fn ($line) => $line !== '');
        $tinyLines = count(array_filter($lines, fn ($line) => mb_strlen($line) <= 2));
        $years = preg_match_all('/\b(19|20)\d{2}\b/', $text);

        return [
            $this->check('email', 'Email address', (bool) preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/', $text),
                'Recruiters need a professional email to contact you.'),
            $this->check('phone', 'Phone number', $this->hasPhone($text),
                'Add a phone number with the country code (e.g. +962).'),
            $this->check('linkedin', 'LinkedIn profile', (bool) preg_match('/linkedin\.com\//i', $text),
                'Add your LinkedIn URL: most IT recruiters check it.'),
            $this->check('github', 'GitHub profile', (bool) preg_match('/github\.com\//i', $text),
                'For an IT graduate, GitHub is proof of your skills: add the link.'),
            $this->check('education', 'Education section', (bool) preg_match('/\b(education|university|bachelor|b\.?sc|degree)\b/i', $text),
                'Add your degree, university and graduation year.'),
            $this->check('projects', 'Projects section', (bool) preg_match('/\bprojects?\b/i', $text),
                'As a fresh graduate, projects are your strongest proof: add a Projects section.'),
            $this->check('skills', 'Skills section', (bool) preg_match('/\b(skills|technologies|tech stack|tools)\b/i', $text),
                'Add a clear Skills section (languages, frameworks, tools).'),
            $this->check('experience', 'Experience / internships', (bool) preg_match('/\b(experience|internship|intern|trainee|bootcamp|training|volunteer)/i', $text),
                'Add internships, training, bootcamps or volunteering, even if short.'),
            $this->check('dates', 'Dates', $years >= 2,
                'Add dates (month and year) to your education and experience.'),
            $this->check('length', 'Length', $words >= 250 && $words <= 900,
                $words < 250
                    ? "Only about {$words} words: add more detail to your projects and experience."
                    : "About {$words} words: a fresh graduate's CV should fit on one page (about 400-700 words)."),
            // Many 1-2 letter lines = the text came out broken, usually from columns, tables or text boxes.
            $this->check('layout', 'Readable layout', count($lines) === 0 || $tinyLines / count($lines) < 0.2,
                'Parts of the text came out broken: columns, tables or text boxes confuse ATS. Use a simple one-column layout.'),
        ];
    }

    /** The share of passed checks, 0-100. */
    public function score(array $checks): int
    {
        return (int) round(100 * count(array_filter($checks, fn ($check) => $check['passed'])) / max(1, count($checks)));
    }

    /** At least 9 digits together (so "2021 - 2025" is not taken for a phone number). */
    private function hasPhone(string $text): bool
    {
        preg_match_all('/\+?\d[\d\s\-().]{7,}\d/', $text, $matches);

        foreach ($matches[0] as $candidate) {
            if (preg_match_all('/\d/', $candidate) >= 9) {
                return true;
            }
        }

        return false;
    }

    private function check(string $key, string $label, bool $passed, string $fix): array
    {
        return ['key' => $key, 'label' => $label, 'passed' => $passed, 'detail' => $passed ? '' : $fix];
    }
}
