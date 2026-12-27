<?php

namespace App\Services\Billing;

use App\Models\GrowthPlan;
use App\Models\Interview;
use App\Models\JobFitAnalysis;
use App\Models\ResumeAnalysis;
use App\Models\ResumeVersion;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Free / Pro limits. Usage is counted from the tables that already exist (no counters to keep in sync):
 * what the user started this calendar month, failed attempts not counted.
 */
class UsageLimits
{
    public const FEATURES = ['interviews', 'job_fit', 'cv_review', 'cv_improve', 'cv_tailor', 'active_plans'];

    private const LABELS = [
        'interviews' => ['mock interview', 'mock interviews'],
        'job_fit' => ['job analysis', 'job analyses'],
        'cv_review' => ['CV review', 'CV reviews'],
        'cv_improve' => ['CV improvement', 'CV improvements'],
        'cv_tailor' => ['tailored CV', 'tailored CVs'],
        'active_plans' => ['learning plan in progress', 'learning plans in progress'],
    ];

    public function isPro(User $user): bool
    {
        return $user->isAdmin() || $user->subscribed('default');
    }

    public function plan(User $user): string
    {
        return $this->isPro($user) ? 'pro' : 'free';
    }

    public function limit(User $user, string $feature): ?int
    {
        return config("manarah.plans.{$this->plan($user)}.{$feature}");
    }

    public function used(User $user, string $feature): int
    {
        $month = now()->startOfMonth();

        return match ($feature) {
            'interviews' => $user->interviews()->where('created_at', '>=', $month)
                ->whereNotIn('status', [Interview::STATUS_FAILED])->count(),
            'job_fit' => $user->jobFitAnalyses()->where('created_at', '>=', $month)
                ->where('status', '!=', JobFitAnalysis::STATUS_FAILED)->count(),
            'cv_review' => ResumeAnalysis::where('user_id', $user->id)->where('created_at', '>=', $month)
                ->where('status', '!=', 'failed')->count(),
            'cv_improve' => $this->versions($user, ResumeVersion::TYPE_ENHANCED, $month),
            'cv_tailor' => $this->versions($user, ResumeVersion::TYPE_TAILORED, $month),
            'active_plans' => $user->growthPlans()->where('status', GrowthPlan::STATUS_ACTIVE)->count(),
        };
    }

    /**
     * Stop here (402) if the user can't start one more.
     * $ignore: what doesn't count for this action (e.g. the plan of the same job, which is replaced).
     */
    public function ensureCan(User $user, string $feature, int $ignore = 0): void
    {
        $limit = $this->limit($user, $feature);
        if ($limit === null) {
            return;
        }

        $used = max(0, $this->used($user, $feature) - $ignore);
        if ($used < $limit) {
            return;
        }

        [$one, $many] = self::LABELS[$feature];
        $what = $limit === 1 ? "your {$one}" : "your {$limit} {$many}";
        $price = config('manarah.pro_price_label');

        $message = $feature === 'active_plans'
            ? "On the free plan you can have {$limit} {$one} at a time. Finish or delete it, or upgrade to Pro ({$price}) to follow more plans."
            : ($this->isPro($user)
                ? "You used {$what} for this month. It resets on ".now()->addMonthNoOverflow()->startOfMonth()->format('j M').'.'
                : "You used {$what} for this month on the free plan. Upgrade to Pro ({$price}) to keep going, or wait until "
                    .now()->addMonthNoOverflow()->startOfMonth()->format('j M').'.');

        throw new LimitReachedException($feature, $limit, $used, $message);
    }

    /** Everything for the Plan page: [feature => [used, limit]]. */
    public function summary(User $user): array
    {
        $summary = [];
        foreach (self::FEATURES as $feature) {
            $summary[$feature] = [
                'label' => ucfirst(self::LABELS[$feature][1]),
                'used' => $this->used($user, $feature),
                'limit' => $this->limit($user, $feature),
                'monthly' => $feature !== 'active_plans',
            ];
        }

        return $summary;
    }

    private function versions(User $user, string $type, Carbon $month): int
    {
        return $user->resumeVersions()->where('type', $type)->where('created_at', '>=', $month)
            ->where('status', '!=', ResumeVersion::STATUS_FAILED)->count();
    }
}
