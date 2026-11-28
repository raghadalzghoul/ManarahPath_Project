<?php

namespace Database\Seeders;

use App\Models\GithubScan;
use App\Models\GrowthPlan;
use App\Models\Interview;
use App\Models\JobFitAnalysis;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\ResumeAnalysis;
use App\Models\ResumeVersion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data for every admin section (CVs, job fit, skill gaps, growth plans,
 * GitHub scans, interviews) so the admin dashboard has something to show.
 *
 * Run:  php artisan db:seed --class=DemoDataSeeder
 * Only runs in the local environment, and only once (demo job titles start with "[Demo]").
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DemoDataSeeder only runs in the local environment.');

            return;
        }

        if (JobPost::where('title', 'like', '[Demo]%')->exists()) {
            $this->command?->info('Demo data already exists, nothing to do.');

            return;
        }

        $users = [
            User::firstOrCreate(
                ['email' => 'test@example.com'],
                ['name' => 'Test User', 'password' => 'password', 'email_verified_at' => now()],
            ),
            User::firstOrCreate(
                ['email' => 'user@test.com'],
                ['name' => 'Normal User', 'password' => 'password'],
            ),
        ];

        $jobs = [
            ['title' => '[Demo] Junior Laravel Developer', 'company_name' => 'Orange Jordan', 'level' => 'junior', 'score' => 68],
            ['title' => '[Demo] Frontend React Developer', 'company_name' => 'Aramex', 'level' => 'mid', 'score' => 54],
        ];

        foreach ($users as $index => $user) {
            $this->seedUser($user, $jobs[$index], $index);
        }

        $this->command?->info('Demo data created for: '.collect($users)->pluck('email')->join(', '));
    }

    private function seedUser(User $user, array $job, int $index): void
    {
        $daysAgo = 5 - $index * 2;

        // ---- Job post
        $jobPost = JobPost::create([
            'user_id' => $user->id,
            'title' => $job['title'],
            'company_name' => $job['company_name'],
            'level' => $job['level'],
            'description' => 'Build and maintain web applications with a modern stack.',
            'requirements' => "Laravel or React\nREST APIs\nGit\nDocker\nUnit testing",
        ]);

        // ---- CV + version + analysis
        $resume = Resume::create([
            'user_id' => $user->id,
            'title' => "{$user->name} - CV",
            'original_filename' => 'cv-'.str($user->name)->slug().'.pdf',
            'file_path' => "resumes/{$user->id}/demo-cv.pdf", // demo path, no real file
            'extracted_text' => "{$user->name}\nSoftware developer\nSkills: PHP, Laravel, MySQL, JavaScript, Git",
            'status' => 'ready',
        ]);

        $version = ResumeVersion::create([
            'user_id' => $user->id,
            'resume_id' => $resume->id,
            'job_post_id' => $jobPost->id,
            'title' => "Tailored for {$job['company_name']}",
            'type' => 'tailored',
            'language' => 'en',
            'template' => 'classic',
            'content' => [
                'summary' => 'Developer focused on clean, tested code.',
                'skills' => ['PHP', 'Laravel', 'MySQL', 'Git'],
            ],
        ]);

        ResumeAnalysis::create([
            'user_id' => $user->id,
            'resume_id' => $resume->id,
            'resume_version_id' => $version->id,
            'status' => 'ready',
            'overall_score' => 74 - $index * 9,
            'parsing_issues' => [],
            'strengths' => ['Clear skills section', 'Relevant projects'],
            'weaknesses' => ['No measurable achievements', 'Summary is too short'],
            'section_feedback' => [
                'experience' => 'Add numbers to show impact.',
                'education' => 'Looks good.',
            ],
            'recommendations' => ['Add 2-3 achievements with numbers', 'Link your GitHub profile'],
            'ai_meta' => ['model' => 'demo', 'tokens' => 0],
        ]);

        // ---- Job fit + skill gaps
        $fit = JobFitAnalysis::create([
            'user_id' => $user->id,
            'job_post_id' => $jobPost->id,
            'resume_id' => $resume->id,
            'resume_version_id' => $version->id,
            'status' => 'ready',
            'match_score' => $job['score'],
            'matched_requirements' => ['REST APIs', 'Git'],
            'missing_requirements' => ['Docker', 'Unit testing'],
            'recommendations' => ['Build a small project with Docker', 'Add tests to an existing project'],
            'ai_meta' => ['model' => 'demo'],
        ]);

        $gaps = collect([
            ['skill_name' => 'Docker', 'importance' => 'high', 'reason' => 'Listed as a requirement, not found in the CV.'],
            ['skill_name' => 'Unit testing', 'importance' => 'medium', 'reason' => 'The job asks for tested code.'],
            ['skill_name' => 'Redis', 'importance' => 'low', 'reason' => 'Nice to have for caching.'],
        ])->map(fn (array $gap) => $fit->skillGaps()->create($gap + [
            'user_id' => $user->id,
            'job_post_id' => $jobPost->id,
            'status' => 'open',
        ]));

        // ---- Growth plan
        $plan = GrowthPlan::create([
            'user_id' => $user->id,
            'job_post_id' => $jobPost->id,
            'title' => "Get ready for {$job['title']}",
            'status' => 'active',
            'target_date' => now()->addDays(30)->toDateString(),
        ]);

        $steps = [
            ['type' => 'course', 'title' => 'Docker for beginners', 'gap' => 0, 'status' => 'done'],
            ['type' => 'project', 'title' => 'Dockerize a Laravel app', 'gap' => 0, 'status' => 'doing'],
            ['type' => 'practice', 'title' => 'Write 10 feature tests', 'gap' => 1, 'status' => 'todo'],
            ['type' => 'reading', 'title' => 'Caching with Redis', 'gap' => 2, 'status' => 'todo'],
        ];

        foreach ($steps as $position => $step) {
            $plan->items()->create([
                'skill_gap_id' => $gaps[$step['gap']]->id,
                'type' => $step['type'],
                'title' => $step['title'],
                'description' => 'Demo step.',
                'search_keywords' => [str($step['title'])->lower()->toString()],
                'position' => $position,
                'status' => $step['status'],
                'due_date' => now()->addDays(7 * ($position + 1))->toDateString(),
                'completed_at' => $step['status'] === 'done' ? now()->subDay() : null,
            ]);
        }

        // ---- GitHub scan + findings
        $username = str($user->name)->slug()->toString();
        $scan = GithubScan::create([
            'user_id' => $user->id,
            'github_url' => "https://github.com/{$username}",
            'github_username' => $username,
            'status' => 'ready',
            'repos_scanned' => 6 + $index,
        ]);

        foreach ([
            ['skill_name' => 'PHP', 'category' => 'language', 'repo_name' => 'shop-api', 'found_in_resume' => true],
            ['skill_name' => 'Laravel', 'category' => 'framework', 'repo_name' => 'shop-api', 'found_in_resume' => true],
            ['skill_name' => 'Docker', 'category' => 'tool', 'repo_name' => 'dev-setup', 'found_in_resume' => false],
            ['skill_name' => 'MySQL', 'category' => 'database', 'repo_name' => 'shop-api', 'found_in_resume' => true],
        ] as $finding) {
            $scan->findings()->create($finding + [
                'user_id' => $user->id,
                'evidence_url' => "https://github.com/{$username}/{$finding['repo_name']}",
                'evidence_summary' => "Uses {$finding['skill_name']} in {$finding['repo_name']}.",
                'status' => 'confirmed',
            ]);
        }

        // ---- Interview: completed with report (first user), in progress (second user)
        $completed = $index === 0;
        $startedAt = now()->subDays($daysAgo)->setTime(18, 30);

        $interview = Interview::create([
            'user_id' => $user->id,
            'job_post_id' => $jobPost->id,
            'resume_id' => $resume->id,
            'resume_version_id' => $version->id,
            'job_snapshot' => [
                'title' => $job['title'],
                'company_name' => $job['company_name'],
                'level' => $job['level'],
            ],
            'language' => $completed ? 'en' : 'ar',
            'interview_type' => $completed ? 'mixed' : 'technical',
            'status' => $completed ? 'completed' : 'in_progress',
            'time_limit_seconds' => 300,
            'started_at' => $startedAt,
            'ended_at' => $completed ? $startedAt->copy()->addSeconds(270) : null,
            'duration_seconds' => $completed ? 270 : null,
            'ended_reason' => $completed ? 'completed' : null,
        ]);

        $questions = [
            ['Tell me about yourself.', 'I am a developer who enjoys building APIs with Laravel.'],
            ['How do you design a REST API?', 'I start from resources, use proper HTTP verbs and status codes.'],
            ['How do you test your code?', $completed ? 'I write feature tests for every endpoint.' : null],
        ];

        foreach ($questions as $position => [$question, $answer]) {
            $turn = $interview->turns()->create([
                'position' => $position + 1,
                'question_text' => $question,
                'answer_text' => $answer,
                'asked_at' => $startedAt->copy()->addSeconds($position * 80),
                'answered_at' => $answer ? $startedAt->copy()->addSeconds($position * 80 + 60) : null,
            ]);

            if ($answer) {
                $turn->analysis()->create([
                    'status' => 'ready',
                    'is_reliable' => true,
                    'content_score' => 70 + $position * 5,
                    'content_feedback' => ['Good structure', 'Add a concrete example'],
                    'speech_pace_wpm' => 135,
                    'filler_word_count' => 3 - $position,
                    'longest_pause_ms' => 1800,
                    'voice_score' => 72,
                    'voice_feedback' => ['Steady pace'],
                    'eye_contact_pct' => 64,
                    'smile_pct' => 20,
                    'facial_score' => 66,
                    'facial_feedback' => ['Look at the camera more'],
                    'overall_score' => 70 + $position * 3,
                    'ai_meta' => ['model' => 'demo'],
                ]);
            }
        }

        if ($completed) {
            $interview->report()->create([
                'overall_score' => 73,
                'content_score' => 75,
                'voice_score' => 72,
                'facial_score' => 66,
                'summary' => 'Clear technical answers. Needs more concrete examples and eye contact.',
                'strengths' => ['Clear explanations', 'Good API knowledge'],
                'improvement_areas' => ['Use the STAR method', 'More eye contact'],
                'practice_actions' => ['Prepare 3 project stories', 'Record a practice answer'],
                'ai_meta' => ['model' => 'demo'],
            ]);
        }
    }
}
