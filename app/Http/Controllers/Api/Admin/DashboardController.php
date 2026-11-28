<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\UserResource;
use App\Models\GithubScan;
use App\Models\GrowthPlan;
use App\Models\Interview;
use App\Models\JobFitAnalysis;
use App\Models\Resume;
use App\Models\ResumeAnalysis;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Cashier\Subscription;

class DashboardController extends Controller
{
    /**
     * GET /api/admin/stats
     * Numbers for the admin dashboard home page (Eloquent only).
     */
    public function stats(): JsonResponse
    {
        $weekAgo = now()->subDays(7);

        return response()->json([
            'data' => [
                'users' => [
                    'total' => User::where('role', User::ROLE_USER)->count(),
                    'admins' => User::admins()->count(),
                    'new_this_week' => User::where('role', User::ROLE_USER)
                        ->where('created_at', '>=', $weekAgo)
                        ->count(),
                    'active' => User::where('role', User::ROLE_USER)->where('is_active', true)->count(),
                    'suspended' => User::where('role', User::ROLE_USER)->where('is_active', false)->count(),
                ],

                'resumes' => [
                    'total' => Resume::count(),
                    'analyses' => ResumeAnalysis::count(),
                    'average_score' => $this->roundOrNull(
                        ResumeAnalysis::whereNotNull('overall_score')->avg('overall_score')
                    ),
                ],

                'job_fit' => [
                    'total' => JobFitAnalysis::count(),
                    'average_match' => $this->roundOrNull(
                        JobFitAnalysis::whereNotNull('match_score')->avg('match_score')
                    ),
                ],

                'interviews' => [
                    'total' => Interview::count(),
                    'completed' => Interview::where('status', 'completed')->count(),
                    'in_progress' => Interview::where('status', 'in_progress')->count(),
                ],

                'growth_plans' => [
                    'total' => GrowthPlan::count(),
                    'active' => GrowthPlan::where('status', 'active')->count(),
                ],

                'github_scans' => GithubScan::count(),

                'subscriptions' => [
                    'active' => Subscription::query()->active()->count(),
                ],

                'signups_last_7_days' => $this->signupsLastDays(7),

                'recent_users' => UserResource::collection(
                    User::where('role', User::ROLE_USER)->latest()->take(5)->get()
                ),
            ],
        ]);
    }

    /**
     * Signups per day, oldest first, with 0 for days without signups:
     * [ ['date' => '2026-11-22', 'count' => 3], ... ]
     * Days are counted in the display timezone (Asia/Amman), not UTC.
     */
    private function signupsLastDays(int $days): array
    {
        $tz = config('app.display_timezone', 'UTC');
        $start = now($tz)->subDays($days - 1)->startOfDay();

        // Eloquent fetch, then group by local day in PHP (no raw SQL needed).
        $countsByDay = User::where('role', User::ROLE_USER)
            ->where('created_at', '>=', $start->copy()->utc())
            ->get(['created_at'])
            ->countBy(fn (User $user) => $user->created_at->timezone($tz)->toDateString());

        return collect(range(0, $days - 1))
            ->map(function (int $i) use ($start, $countsByDay) {
                $date = $start->copy()->addDays($i)->toDateString();

                return ['date' => $date, 'count' => $countsByDay->get($date, 0)];
            })
            ->all();
    }

    private function roundOrNull($value): ?float
    {
        return $value === null ? null : round((float) $value, 1);
    }
}
