<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\UsageLimits;
use App\Http\Resources\GrowthPlanResource;
use App\Http\Resources\SkillGapResource;
use App\Jobs\GenerateGrowthPlanJob;
use App\Models\GrowthPlan;
use App\Models\GrowthPlanItem;
use App\Models\JobPost;
use App\Models\SkillGap;
use App\Services\Github\GithubEvidence;
use App\Services\Skills\GrowthPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Skill Development: the skill gaps (from Job-Fit or added by hand) and the learning plans that close them. */
class SkillDevelopmentController extends Controller
{
    /** GET /api/skills  →  every job with skill gaps, its gaps, and its current plan */
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $gaps = $user->skillGaps()->get()->groupBy('job_post_id');
        $findings = GithubEvidence::latestFindings($user);

        $plans = $user->growthPlans()
            ->where('status', '!=', GrowthPlan::STATUS_ARCHIVED)
            ->with(['jobPost', 'items'])
            ->latest('id')
            ->get()
            ->unique('job_post_id')
            ->keyBy('job_post_id');

        $jobs = JobPost::whereIn('id', $gaps->keys())->latest('id')->get()->map(fn ($job) => [
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'company_name' => $job->company_name,
                'own' => $job->title === SkillGap::OWN_GOALS_TITLE,
            ],
            'gaps' => $gaps[$job->id]->sortBy(
                fn ($gap) => ['high' => 0, 'medium' => 1, 'low' => 2][$gap->importance] ?? 3
            )->values()->map(fn ($gap) => (new SkillGapResource($gap))->resolve($request) + [
                // Shown in a public repository? Then the skill is proven, not only ticked.
                'github' => self::githubProof($gap->skill_name, $findings),
            ]),
            'plan' => isset($plans[$job->id]) ? new GrowthPlanResource($plans[$job->id]) : null,
        ]);

        return response()->json(['data' => ['jobs' => $jobs]]);
    }

    /** The first GitHub proof of a skill, or null. */
    public static function githubProof(string $skill, $findings): ?array
    {
        $proof = GithubEvidence::forSkill($skill, $findings)->first();

        return $proof ? ['repo' => $proof->repo_name, 'url' => $proof->evidence_url, 'summary' => $proof->evidence_summary] : null;
    }

    /** POST /api/skills/gaps  →  a skill the candidate wants to learn (not from Job-Fit); IT skills only */
    public function addGap(Request $request, GrowthPlanner $planner): JsonResponse
    {
        $data = $request->validate([
            'skill_name' => ['required', 'string', 'min:2', 'max:60'],
            'importance' => ['nullable', Rule::in(['high', 'medium', 'low'])],
        ]);
        $user = $request->user();
        $name = trim($data['skill_name']);

        if (! $planner->isItSkill($name)) {
            throw ValidationException::withMessages([
                'skill_name' => 'ManaraPath is made for technology (IT) skills. This skill is outside the IT field.',
            ]);
        }

        // The skills added by hand live under one "job" of the candidate's own learning goals.
        $job = $user->jobPosts()->firstOrCreate(
            ['title' => SkillGap::OWN_GOALS_TITLE],
            ['scope' => ['status' => 'ok', 'manual' => true]]
        );

        if ($job->skillGaps()->where('skill_name', $name)->exists()) {
            throw ValidationException::withMessages(['skill_name' => 'This skill is already in your list.']);
        }

        $gap = $job->skillGaps()->create([
            'user_id' => $user->id,
            'skill_name' => $name,
            'importance' => $data['importance'] ?? 'medium',
            'reason' => 'Added by you.',
            'status' => SkillGap::OPEN,
        ]);

        return (new SkillGapResource($gap))->response()->setStatusCode(201);
    }

    /** DELETE /api/skills/gaps/{gap} */
    public function deleteGap(SkillGap $gap): Response
    {
        Gate::authorize('delete', $gap);

        $gap->delete();

        return response()->noContent();
    }

    /** POST /api/growth-plans  →  a new plan for one job's open gaps (the AI writes it in the background) */
    public function createPlan(Request $request, UsageLimits $limits): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'job_post_id' => ['required', 'integer', Rule::exists('job_posts', 'id')->where('user_id', $user->id)],
            'hours_per_week' => ['required', 'integer', 'min:2', 'max:40'],
        ]);

        $job = JobPost::find($data['job_post_id']);
        $open = $job->skillGaps()->where('status', '!=', SkillGap::CLOSED)->count();

        abort_if($open === 0, 422, 'There are no open skill gaps for this job.');

        // Free plan: one plan in progress at a time (a new plan for the SAME job replaces it, so it doesn't count).
        $limits->ensureCan($user, 'active_plans', ignore: $user->growthPlans()
            ->where('job_post_id', $job->id)->where('status', GrowthPlan::STATUS_ACTIVE)->exists() ? 1 : 0);

        $plan = DB::transaction(function () use ($user, $job, $data) {
            // One current plan per job: a new plan replaces the old one.
            $user->growthPlans()->where('job_post_id', $job->id)->where('status', GrowthPlan::STATUS_ACTIVE)
                ->update(['status' => GrowthPlan::STATUS_ARCHIVED]);

            return $user->growthPlans()->create([
                'job_post_id' => $job->id,
                'title' => $job->title === SkillGap::OWN_GOALS_TITLE ? 'My learning plan' : "Plan for {$job->title}",
                'hours_per_week' => $data['hours_per_week'],
                'status' => GrowthPlan::STATUS_ACTIVE,
                'generation_status' => GrowthPlan::GENERATION_PENDING,
            ]);
        });

        GenerateGrowthPlanJob::dispatch($plan);

        return (new GrowthPlanResource($plan->load('jobPost')))->response()->setStatusCode(201);
    }

    /** GET /api/growth-plans/{plan} */
    public function showPlan(GrowthPlan $plan): GrowthPlanResource
    {
        Gate::authorize('view', $plan);

        return new GrowthPlanResource($plan->load(['jobPost', 'items.skillGap']));
    }

    /** DELETE /api/growth-plans/{plan}  →  the plan (the skill gaps stay) */
    public function deletePlan(GrowthPlan $plan): Response
    {
        Gate::authorize('delete', $plan);

        DB::transaction(function () use ($plan) {
            $gapIds = $plan->items()->whereNotNull('skill_gap_id')->pluck('skill_gap_id');
            $plan->delete();
            SkillGap::whereIn('id', $gapIds)->where('status', SkillGap::IN_PROGRESS)->update(['status' => SkillGap::OPEN]);
        });

        return response()->noContent();
    }

    /** PATCH /api/growth-plan-items/{item}  →  todo / doing / done; the skill and the plan follow */
    public function updateItem(Request $request, GrowthPlanItem $item): GrowthPlanResource
    {
        $plan = $item->growthPlan;
        Gate::authorize('update', $plan);

        $data = $request->validate(['status' => ['required', Rule::in([GrowthPlanItem::TODO, GrowthPlanItem::DOING, GrowthPlanItem::DONE])]]);

        DB::transaction(function () use ($item, $plan, $data) {
            $item->update([
                'status' => $data['status'],
                'completed_at' => $data['status'] === GrowthPlanItem::DONE ? ($item->completed_at ?? now()) : null,
            ]);

            // The skill: closed when all its steps are done, in progress when one is started.
            if ($gap = $item->skillGap) {
                $statuses = $plan->items()->where('skill_gap_id', $gap->id)->pluck('status');
                $gap->update(['status' => match (true) {
                    $statuses->every(fn ($status) => $status === GrowthPlanItem::DONE) => SkillGap::CLOSED,
                    $statuses->contains(fn ($status) => $status !== GrowthPlanItem::TODO) => SkillGap::IN_PROGRESS,
                    default => SkillGap::OPEN,
                }]);
            }

            // The plan: completed when every step is done.
            $allDone = $plan->items()->where('status', '!=', GrowthPlanItem::DONE)->doesntExist();
            $plan->update(['status' => $allDone ? GrowthPlan::STATUS_COMPLETED : GrowthPlan::STATUS_ACTIVE]);
        });

        return new GrowthPlanResource($plan->fresh(['jobPost', 'items.skillGap']));
    }
}
