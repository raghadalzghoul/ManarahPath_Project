<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GithubScan;
use App\Models\GrowthPlan;
use App\Models\GrowthPlanItem;
use App\Models\Interview;
use App\Models\JobFitAnalysis;
use App\Models\Resume;
use App\Models\ResumeAnalysis;
use App\Models\ResumeVersion;
use App\Models\SkillGap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The candidate's dashboard: real numbers from every feature, and the next steps to take. */
class OverviewController extends Controller
{
    /** GET /api/overview */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        // ---- CV ----
        $readyCvs = $user->resumes()->where('status', Resume::STATUS_READY)->count();
        $versions = $user->resumeVersions()->where('status', ResumeVersion::STATUS_READY)->count();
        $cvAnalysis = ResumeAnalysis::where('user_id', $user->id)->where('status', 'ready')->latest('id')->first();

        // ---- Job-Fit ----
        $fits = $user->jobFitAnalyses()->with('jobPost')->where('status', JobFitAnalysis::STATUS_READY)->latest('id')->get();
        $latestFit = $fits->first();

        // ---- Skills ----
        $gaps = $user->skillGaps()->get();
        $openGaps = $gaps->where('status', '!=', SkillGap::CLOSED);
        $plans = $user->growthPlans()->with('items')->where('status', '!=', GrowthPlan::STATUS_ARCHIVED)
            ->where('generation_status', GrowthPlan::GENERATION_READY)->latest('id')->get();
        $activePlan = $plans->firstWhere('status', GrowthPlan::STATUS_ACTIVE);
        $planItems = $plans->flatMap->items;
        $nextStep = $activePlan?->items->sortBy('position')->first(fn ($item) => $item->status !== GrowthPlanItem::DONE);

        // ---- Interviews ----
        $interviews = $user->interviews()->with('report')->where('status', Interview::STATUS_COMPLETED)->latest('id')->get();
        $scored = $interviews->filter(fn ($interview) => $interview->report?->status === 'ready' && $interview->report->overall_score !== null);
        $lastInterview = $interviews->first();

        // ---- GitHub ----
        $github = $user->githubScans()->where('status', GithubScan::READY)->latest('id')->first();

        $data = [
            'name' => $user->name,
            'cv' => [
                'uploaded' => $readyCvs,
                'versions' => $versions,
                'score' => $cvAnalysis?->overall_score,
                'analysis_resume_id' => $cvAnalysis?->resume_id,
                'analyzed_at' => $cvAnalysis?->created_at,
            ],
            'job_fit' => [
                'count' => $fits->count(),
                'best' => $fits->max('match_score'),
                'latest' => $latestFit ? [
                    'id' => $latestFit->id,
                    'title' => $latestFit->jobPost?->title,
                    'company_name' => $latestFit->jobPost?->company_name,
                    'score' => $latestFit->match_score,
                    'created_at' => $latestFit->created_at,
                ] : null,
            ],
            'skills' => [
                'gaps_open' => $openGaps->count(),
                'gaps_closed' => $gaps->count() - $openGaps->count(),
                'plan' => $activePlan ? [
                    'id' => $activePlan->id,
                    'title' => $activePlan->title,
                    'percent' => $activePlan->items->count() ? (int) round(100 * $activePlan->items->where('status', GrowthPlanItem::DONE)->count() / $activePlan->items->count()) : 0,
                    'next_step' => $nextStep?->title,
                ] : null,
                'steps_done' => $planItems->where('status', GrowthPlanItem::DONE)->count(),
            ],
            'interviews' => [
                'count' => $interviews->count(),
                'last_score' => $scored->first()?->report->overall_score,
                'last_id' => $scored->first()?->id,
                'last_at' => $lastInterview?->ended_at ?? $lastInterview?->updated_at,
                // Oldest → newest, for the small progress chart.
                'scores' => $scored->take(6)->reverse()->map(fn ($interview) => [
                    'id' => $interview->id,
                    'score' => $interview->report->overall_score,
                    'title' => $interview->job_snapshot['title'] ?? 'Interview',
                ])->values(),
            ],
            'github' => $github ? [
                'username' => $github->github_username,
                'skills' => $github->findings()->distinct()->count('skill_name'),
                'not_in_cv' => $github->findings()->where('found_in_resume', false)->distinct()->count('skill_name'),
                'scanned_at' => $github->created_at,
            ] : null,
        ];

        $data['next_steps'] = $this->nextSteps($data, $openGaps->count(), $activePlan, $lastInterview);
        $data['activity'] = $this->activity($user);

        return response()->json(['data' => $data]);
    }

    /** What to do next, most important first (max 3). Each: key, title, text, link. */
    private function nextSteps(array $data, int $openGaps, ?GrowthPlan $plan, ?Interview $lastInterview): array
    {
        $steps = [];
        $cv = $data['cv'];

        if ($cv['uploaded'] + $cv['versions'] === 0) {
            $steps[] = ['key' => 'cv', 'title' => 'Add your CV', 'text' => 'Upload your CV or build one: every other tool starts from it.', 'link' => '/dashboard/cv'];
        } elseif ($cv['score'] === null && $cv['uploaded'] > 0) {
            $steps[] = ['key' => 'cv-analysis', 'title' => 'Get your CV reviewed', 'text' => 'See your score and what to fix, in about a minute.', 'link' => '/dashboard/cv'];
        } elseif ($cv['score'] !== null && $cv['score'] < 70) {
            $steps[] = ['key' => 'cv-improve', 'title' => 'Improve your CV', 'text' => "Your CV scored {$cv['score']}. Let the AI improve the wording (it never invents anything).", 'link' => '/dashboard/cv'];
        }

        if ($data['job_fit']['count'] === 0) {
            $steps[] = ['key' => 'job-fit', 'title' => 'Check your fit for a real job', 'text' => 'Paste a job post and see what you already have and what is missing.', 'link' => '/dashboard/job-fit'];
        }

        if ($openGaps > 0 && ! $plan) {
            $steps[] = ['key' => 'plan', 'title' => 'Build your learning plan', 'text' => "{$openGaps} skill ".($openGaps === 1 ? 'gap is' : 'gaps are').' waiting. Get a week-by-week plan.', 'link' => '/dashboard/skills'];
        } elseif ($plan && $data['skills']['plan']['next_step']) {
            $steps[] = ['key' => 'plan-next', 'title' => 'Continue your plan', 'text' => 'Next: '.$data['skills']['plan']['next_step'], 'link' => "/dashboard/skills/{$plan->id}"];
        }

        if (! $lastInterview || $lastInterview->updated_at->lt(now()->subDays(14))) {
            $latestFit = $data['job_fit']['latest'];
            $steps[] = $latestFit
                ? ['key' => 'interview', 'title' => 'Practice an interview', 'text' => "A mock interview for “{$latestFit['title']}”, with your CV.", 'link' => "/dashboard/interviews?jobFit={$latestFit['id']}"]
                : ['key' => 'interview', 'title' => 'Practice an interview', 'text' => 'A short voice interview with an AI interviewer, with a full report.', 'link' => '/dashboard/interviews'];
        }

        if (! $data['github']) {
            $steps[] = ['key' => 'github', 'title' => 'Scan your GitHub', 'text' => 'Find the skills your repositories prove, and the ones missing from your CV.', 'link' => '/dashboard/github'];
        } elseif ($data['github']['not_in_cv'] > 0) {
            $steps[] = ['key' => 'github-cv', 'title' => 'Add your GitHub skills to your CV', 'text' => "{$data['github']['not_in_cv']} skills from your GitHub are not on your CV yet.", 'link' => '/dashboard/github'];
        }

        return array_slice($steps, 0, 3);
    }

    /** The latest things the candidate did, across every feature (max 6). */
    private function activity($user): array
    {
        $items = collect();

        foreach (ResumeAnalysis::where('user_id', $user->id)->where('status', 'ready')->latest('id')->limit(3)->get() as $item) {
            $items->push(['type' => 'cv', 'text' => "CV reviewed: {$item->overall_score}/100", 'link' => "/dashboard/cv/{$item->resume_id}/analysis", 'at' => $item->created_at]);
        }
        foreach ($user->jobFitAnalyses()->with('jobPost')->where('status', 'ready')->latest('id')->limit(3)->get() as $item) {
            $items->push(['type' => 'job-fit', 'text' => "Job-Fit: {$item->match_score}% for {$item->jobPost?->title}", 'link' => "/dashboard/job-fit/{$item->id}", 'at' => $item->created_at]);
        }
        foreach ($user->interviews()->with('report')->where('status', Interview::STATUS_COMPLETED)->latest('id')->limit(3)->get() as $item) {
            $score = $item->report?->overall_score;
            $items->push(['type' => 'interview', 'text' => 'Interview: '.($item->job_snapshot['title'] ?? 'practice').($score !== null ? " ({$score}/100)" : ''), 'link' => "/dashboard/interviews/{$item->id}/report", 'at' => $item->ended_at ?? $item->updated_at]);
        }
        foreach (GrowthPlanItem::whereHas('growthPlan', fn ($query) => $query->where('user_id', $user->id))->where('status', GrowthPlanItem::DONE)->latest('completed_at')->limit(3)->get() as $item) {
            $items->push(['type' => 'skill', 'text' => "Step done: {$item->title}", 'link' => "/dashboard/skills/{$item->growth_plan_id}", 'at' => $item->completed_at]);
        }

        return $items->filter(fn ($item) => $item['at'])->sortByDesc('at')->take(6)->values()->all();
    }
}
