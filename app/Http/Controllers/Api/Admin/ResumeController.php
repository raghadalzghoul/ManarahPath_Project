<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FiltersAdminLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminListRequest;
use App\Http\Resources\Admin\ResumeAnalysisResource;
use App\Http\Resources\Admin\ResumeResource;
use App\Models\Resume;
use App\Models\ResumeAnalysis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ResumeController extends Controller
{
    use FiltersAdminLists;

    /**
     * GET /api/admin/resumes
     * ?user_id=&status=pending|ready|failed&search=&from=&to=&sort=newest|oldest&per_page=
     */
    public function index(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $resumes = Resume::query()
            ->with('user:id,name,email')
            ->withCount(['analyses', 'versions'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('original_filename', 'like', "%{$search}%");
                    $this->orWhereUserMatches($q, $search);
                });
            })
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return ResumeResource::collection($resumes);
    }

    /** GET /api/admin/resumes/{resume}  ->  resume + extracted text + analyses + versions */
    public function show(Resume $resume): ResumeResource
    {
        $resume->load([
            'user:id,name,email',
            'analyses' => fn ($query) => $query->latest(),
            'versions' => fn ($query) => $query->latest(),
        ]);

        return new ResumeResource($resume);
    }

    /**
     * GET /api/admin/resume-analyses
     * All CV analyses (also of CVs that were replaced/deleted).
     * ?user_id=&status=&min_score=&max_score=&from=&to=&sort=newest|oldest|score_high|score_low
     */
    public function analyses(AdminListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $analyses = ResumeAnalysis::query()
            ->with(['user:id,name,email', 'resume:id,title,original_filename'])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $q) => $this->orWhereUserMatches($q, $search)
            ))
            ->tap(fn (Builder $query) => $this->applyCommonFilters($query, $filters, scoreColumn: 'overall_score'))
            ->paginate($this->perPage($filters))
            ->withQueryString();

        return ResumeAnalysisResource::collection($analyses);
    }
}
