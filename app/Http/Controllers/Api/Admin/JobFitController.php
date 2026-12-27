<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\JobFitAnalysisResource;
use App\Http\Resources\Admin\SkillGapResource;
use App\Models\JobFitAnalysis;
use App\Models\SkillGap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JobFitController extends Controller
{
    use FiltersAdminLists;

    /**
     * GET /api/admin/job-fit
     * ?user_id=&status=&search=(job title, company, user)&min_score=&max_score=&from=&to=&sort=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $analyses = JobFitAnalysis::query()
            ->with(['user:id,name,email', 'jobPost:id,title,company_name,level'])
            ->withCount('skillGaps')
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->whereHas('jobPost', fn (Builder $job) => $job
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%"));
                    $this->orWhereUserMatches($q, $search);
                });
            })
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters, scoreColumn: 'match_score'))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return JobFitAnalysisResource::collection($analyses);
    }

    /** GET /api/admin/job-fit/{jobFitAnalysis}  ->  full result + skill gaps */
    public function show(JobFitAnalysis $jobFitAnalysis): JobFitAnalysisResource
    {
        $jobFitAnalysis->load([
            'user:id,name,email',
            'jobPost:id,title,company_name,level,scope',
            'resume:id,title,original_filename',
            'resumeVersion:id,title',
            'skillGaps',
        ]);

        // Most important gaps first: high, medium, low.
        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        $jobFitAnalysis->setRelation('skillGaps', $jobFitAnalysis->skillGaps
            ->sortBy(fn ($gap) => $order[$gap->importance] ?? 3)
            ->values());

        return new JobFitAnalysisResource($jobFitAnalysis);
    }

    /**
     * GET /api/admin/skill-gaps
     * ?user_id=&status=open|in_progress|closed&importance=high|medium|low&search=(skill name)
     */
    public function skillGaps(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $gaps = SkillGap::query()
            ->with(['user:id,name,email', 'jobPost:id,title,company_name,level'])
            ->when($filters['importance'] ?? null, fn (Builder $q, $importance) => $q->where('importance', $importance))
            ->when($filters['search'] ?? null, fn (Builder $q, $search) => $q->where('skill_name', 'like', "%{$search}%"))
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return SkillGapResource::collection($gaps);
    }

    /**
     * GET /api/admin/skill-gaps/top
     * The skills users are missing most often (helps decide what content to add).
     */
    public function topSkillGaps(): JsonResponse
    {
        $top = SkillGap::query()
            ->get(['skill_name', 'importance', 'user_id'])
            ->groupBy(fn (SkillGap $gap) => mb_strtolower(trim($gap->skill_name)))
            ->map(fn ($gaps) => [
                'skill_name' => $gaps->first()->skill_name,
                'total' => $gaps->count(),
                'users' => $gaps->unique('user_id')->count(),
                'high_importance' => $gaps->where('importance', 'high')->count(),
            ])
            ->sortByDesc('total')
            ->take(10)
            ->values();

        return response()->json(['data' => $top]);
    }
}
